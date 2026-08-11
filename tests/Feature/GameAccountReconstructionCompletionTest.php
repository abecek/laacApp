<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Auth\Notifications\PublicUserEmailVerificationNotification;
use App\Application\GameAccount\CompleteGameAccountReconstruction;
use App\Application\GameAccount\CreateGameAccountReconstructionToken;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\GameAccountOperationsLogger;
use App\Application\GameAccount\Notifications\GameAccountReconstructionCompletedNotification;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use App\Support\Correlation\CorrelationContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\Support\GameAccount\FakePasswordWriterDriver;
use Tests\TestCase;

class GameAccountReconstructionCompletionTest extends TestCase
{
    use RefreshDatabase;

    private const string NEW_PASSWORD = 'RebuiltPassword123!';

    private FakePasswordWriterDriver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('game-account.enabled', true);
        config()->set('game-driver.driver', 'fake-writer');
        config()->set('game-driver.profile', 'fake-v1');
        config()->set('game-driver.server_key', 'primary');
        $this->driver = new FakePasswordWriterDriver;
        $this->app->make(GameDriverRegistry::class)->register(
            'fake-writer',
            fn (string $profile): FakePasswordWriterDriver => $this->driver,
        );
    }

    public function test_opening_the_link_renders_the_form_without_consuming_it(): void
    {
        [$record, $rawToken] = $this->deliveredRecord();

        $this->get(route('game-account.reconstruct.show', ['token' => $rawToken]))
            ->assertOk()
            ->assertSee('Recover Game Account')
            ->assertSee($record->account_name);

        $this->assertNull($record->tokens()->sole()->used_at);
        $this->assertSame(GameAccountReconstructionStatus::LinkSent, $record->refresh()->status);
        $this->assertSame(0, User::query()->count());
    }

    public function test_expired_and_invalid_links_render_distinct_copy(): void
    {
        [$record, $rawToken] = $this->deliveredRecord();
        $record->tokens()->sole()->forceFill(['expires_at' => now()->subHour()])->save();

        $this->get(route('game-account.reconstruct.show', ['token' => $rawToken]))
            ->assertOk()
            ->assertSee('has expired');

        $this->get(route('game-account.reconstruct.show', ['token' => 'not-a-real-token']))
            ->assertOk()
            ->assertSee('no longer valid');
    }

    public function test_completion_creates_an_active_identity_and_writes_the_engine_password(): void
    {
        Notification::fake();
        [$record, $rawToken] = $this->deliveredRecord();

        $this->submit($rawToken)->assertOk()->assertSee('Your account is ready');

        $user = User::query()->sole();
        $this->assertSame('Legacyplayer', $user->nickname);
        $this->assertSame('legacy@example.com', $user->email);
        $this->assertSame(PublicUserStatus::Active, $user->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(password_verify(self::NEW_PASSWORD, (string) $user->password));

        $link = UserGameAccountLink::query()->sole();
        $this->assertSame(GameAccountLinkStatus::Active, $link->status);
        $this->assertSame('42', $link->external_account_id);

        $record->refresh();
        $this->assertSame(GameAccountReconstructionStatus::Completed, $record->status);
        $this->assertNotNull($record->completed_at);
        $this->assertSame($user->getKey(), $record->user_id);
        $this->assertNotNull($record->tokens()->sole()->used_at);

        $this->assertCount(1, $this->driver->passwordWrites);
        $this->assertSame('42', $this->driver->passwordWrites[0]->externalAccountId);
        $this->assertSame(self::NEW_PASSWORD, $this->driver->passwordWrites[0]->plainPassword);

        $this->assertDatabaseHas('game_account_operations', [
            'operation_type' => 'reconstruct',
            'status' => 'completed',
            'user_id' => $user->getKey(),
        ]);

        Notification::assertSentTo($user, GameAccountReconstructionCompletedNotification::class);
        Notification::assertNotSentTo($user, PublicUserEmailVerificationNotification::class);
    }

    public function test_a_used_link_cannot_be_replayed(): void
    {
        Notification::fake();
        [, $rawToken] = $this->deliveredRecord();
        $this->submit($rawToken)->assertOk();

        $this->submit($rawToken)->assertOk()->assertSee('no longer valid');

        $this->assertSame(1, User::query()->count());
        $this->assertCount(1, $this->driver->passwordWrites);
    }

    public function test_a_nickname_taken_after_delivery_parks_the_record_without_creating_an_identity(): void
    {
        Notification::fake();
        [$record, $rawToken] = $this->deliveredRecord();
        User::factory()->create(['nickname' => 'LEGACYPLAYER', 'email' => 'someone@example.com']);

        $this->submit($rawToken)->assertOk()->assertSee('can no longer be reconstructed');

        $record->refresh();
        $this->assertSame(GameAccountReconstructionStatus::Conflict, $record->status);
        $this->assertSame(GameAccountReconstructionConflict::NicknameTaken, $record->conflict_reason);
        $this->assertNotNull($record->tokens()->sole()->revoked_at);
        $this->assertSame(1, User::query()->count(), 'Only the pre-existing identity may exist.');
        $this->assertSame([], $this->driver->passwordWrites);
    }

    public function test_an_engine_failure_leaves_the_link_usable(): void
    {
        Notification::fake();
        [$record, $rawToken] = $this->deliveredRecord();
        $this->driver->failWith = GameAccountFailureCategory::SourceUnavailable;

        $this->submit($rawToken)->assertOk()->assertSee('game server is unavailable');

        $record->refresh();
        $this->assertSame(GameAccountReconstructionStatus::LinkSent, $record->status);
        $this->assertNull($record->tokens()->sole()->used_at);
        $this->assertNull($record->tokens()->sole()->revoked_at);
        $this->assertSame(0, User::query()->count());
        $this->assertDatabaseHas('game_account_operations', [
            'operation_type' => 'reconstruct',
            'status' => 'failed',
            'failure_category' => 'source_unavailable',
        ]);
    }

    public function test_repeated_submissions_are_rate_limited(): void
    {
        Notification::fake();
        config()->set('accounts.login.failed_attempts_limit', 2);
        [, $rawToken] = $this->deliveredRecord();
        $this->driver->failWith = GameAccountFailureCategory::SourceUnavailable;

        $this->submit($rawToken)->assertOk();
        $this->submit($rawToken)->assertOk();

        $this->submit($rawToken)->assertOk()->assertSee('Too many');
    }

    public function test_a_record_from_another_schema_profile_blocks_completion(): void
    {
        Notification::fake();
        [$record, $rawToken] = $this->deliveredRecord();
        // The record was imported under a profile the installation no longer runs.
        $record->forceFill(['driver_profile' => 'retired-profile'])->save();

        $this->submit($rawToken)->assertOk()->assertSee('game server is unavailable');

        $this->assertSame(0, User::query()->count());
        $this->assertSame([], $this->driver->passwordWrites);
        $this->assertSame(GameAccountReconstructionStatus::LinkSent, $record->refresh()->status);
    }

    #[DataProvider('unfinishedOperationStatusProvider')]
    public function test_a_fresh_unfinished_operation_blocks_a_second_completion_before_the_engine_write(
        GameAccountOperationStatus $status,
    ): void {
        Notification::fake();
        [$record, $rawToken] = $this->deliveredRecord();
        $token = $record->tokens()->sole();
        $operation = $this->unfinishedOperation($record, $token->getKey(), $status);

        try {
            $this->app->make(CompleteGameAccountReconstruction::class)->complete($rawToken, self::NEW_PASSWORD);
            $this->fail("Expected a fresh [{$status->value}] operation to block another completion.");
        } catch (GameAccountOperationException $exception) {
            $this->assertSame(GameAccountFailureCategory::OperationInProgress, $exception->failureCategory);
        }

        $this->assertSame([], $this->driver->passwordWrites);
        $this->assertSame($status, $operation->refresh()->status);
        $this->assertSame(0, User::query()->count());
        $this->assertSame(GameAccountReconstructionStatus::LinkSent, $record->refresh()->status);
    }

    /** @return array<string, array{GameAccountOperationStatus}> */
    public static function unfinishedOperationStatusProvider(): array
    {
        return [
            'claim prepared by another request' => [GameAccountOperationStatus::Prepared],
            'engine write committed by another request' => [GameAccountOperationStatus::GameCommitted],
        ];
    }

    public function test_logger_failure_after_the_local_commit_does_not_corrupt_the_completed_state(): void
    {
        Notification::fake();
        [$record, $rawToken] = $this->deliveredRecord();
        $infoCalls = 0;

        /** @var LoggerInterface&MockInterface $channel */
        $channel = Mockery::mock(LoggerInterface::class);
        /** @var Mockery\Expectation $infoExpectation */
        $infoExpectation = $channel->shouldReceive('info');
        $infoExpectation
            ->twice()
            ->andReturnUsing(static function () use (&$infoCalls): void {
                $infoCalls++;

                if ($infoCalls === 2) {
                    throw new RuntimeException('Synthetic post-commit logger failure.');
                }
            });
        /** @var Mockery\Expectation $errorExpectation */
        $errorExpectation = $channel->shouldReceive('error');
        $errorExpectation->zeroOrMoreTimes();

        /** @var LogManager&MockInterface $logManager */
        $logManager = Mockery::mock(LogManager::class);
        /** @var Mockery\Expectation $channelExpectation */
        $channelExpectation = $logManager->shouldReceive('channel');
        $channelExpectation
            ->with('game_account_operations')
            ->andReturn($channel);
        $logger = new GameAccountOperationsLogger(
            $logManager,
            $this->app->make(CorrelationContext::class),
            $this->app->make(AuthFactory::class),
        );
        $completion = $this->app->makeWith(CompleteGameAccountReconstruction::class, ['logger' => $logger]);
        $thrown = null;

        try {
            $completion->complete($rawToken, self::NEW_PASSWORD);
        } catch (RuntimeException $exception) {
            $thrown = $exception;
        }

        $record->refresh();
        $operation = GameAccountOperation::query()->sole();
        $this->assertSame(GameAccountReconstructionStatus::Completed, $record->status);
        $this->assertSame(GameAccountOperationStatus::Completed, $operation->status);
        $this->assertNotNull($record->tokens()->sole()->used_at);
        $this->assertSame(1, User::query()->count());
        $this->assertNull($thrown, 'A logging outage after commit must not turn success into a user-visible failure.');
    }

    #[DataProvider('unfinishedOperationStatusProvider')]
    public function test_a_stale_unfinished_operation_is_recovered_safely(
        GameAccountOperationStatus $status,
    ): void {
        Notification::fake();
        config()->set('game-account.reconstruction.completion_prepared_timeout_seconds', 30);
        [$record, $rawToken] = $this->deliveredRecord();
        $token = $record->tokens()->sole();
        $operation = $this->unfinishedOperation(
            $record,
            $token->getKey(),
            $status,
            now()->subSeconds(31),
        );

        $user = $this->app->make(CompleteGameAccountReconstruction::class)
            ->complete($rawToken, self::NEW_PASSWORD);

        $this->assertTrue($user->exists);
        $this->assertCount(1, $this->driver->passwordWrites);
        $this->assertSame(GameAccountOperationStatus::Completed, $operation->refresh()->status);
        $this->assertSame(2, $operation->attempt_count);
        $this->assertSame(GameAccountReconstructionStatus::Completed, $record->refresh()->status);
    }

    public function test_completion_preflight_rejects_an_account_promoted_to_privileged_after_delivery(): void
    {
        Notification::fake();
        [$record, $rawToken] = $this->deliveredRecord();
        $record->forceFill(['privileged' => true])->save();

        $this->submit($rawToken)->assertOk()->assertSee('can no longer be reconstructed');

        $this->assertSame(GameAccountReconstructionStatus::Excluded, $record->refresh()->status);
        $this->assertNotNull($record->tokens()->sole()->revoked_at);
        $this->assertSame([], $this->driver->passwordWrites);
        $this->assertSame(0, User::query()->count());
    }

    public function test_operation_identity_uses_the_exact_active_token_instead_of_the_latest_record_token(): void
    {
        Notification::fake();
        [$record] = $this->deliveredRecord();
        $oldToken = $record->tokens()->sole();
        $newToken = $this->app->make(CreateGameAccountReconstructionToken::class)->create($record);
        $this->unfinishedOperation($record, $oldToken->getKey(), GameAccountOperationStatus::Prepared);

        $user = $this->app->make(CompleteGameAccountReconstruction::class)
            ->complete($newToken->rawToken, self::NEW_PASSWORD);

        $this->assertTrue($user->exists);
        $this->assertCount(1, $this->driver->passwordWrites);
        $this->assertSame(2, GameAccountOperation::query()->count());
    }

    private function submit(string $rawToken): TestResponse
    {
        return $this->post(route('game-account.reconstruct.store', ['token' => $rawToken]), [
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ]);
    }

    /** @return array{0: GameAccountReconstruction, 1: string} */
    private function deliveredRecord(): array
    {
        $record = GameAccountReconstruction::query()->create([
            'server_key' => 'primary',
            'driver_key' => 'fake-writer',
            'driver_profile' => 'fake-v1',
            'external_account_id' => '42',
            'account_name' => 'Legacyplayer',
            'account_name_normalized' => 'legacyplayer',
            'email' => 'Legacy@Example.com',
            'email_normalized' => 'legacy@example.com',
            'privileged' => false,
            'status' => GameAccountReconstructionStatus::LinkSent,
            'imported_at' => now(),
            'last_imported_at' => now(),
            'link_sent_at' => now(),
            'link_send_count' => 1,
        ]);
        $created = $this->app->make(CreateGameAccountReconstructionToken::class)->create($record);

        return [$record, $created->rawToken];
    }

    private function unfinishedOperation(
        GameAccountReconstruction $record,
        int $tokenId,
        GameAccountOperationStatus $status,
        ?\DateTimeInterface $startedAt = null,
    ): GameAccountOperation {
        $idempotencyKey = hash('sha256', implode('|', [
            GameAccountOperationType::Reconstruct->value,
            $record->server_key,
            $record->driver_key,
            $record->driver_profile,
            (string) $record->getKey(),
            (string) $tokenId,
        ]));

        return GameAccountOperation::query()->create([
            'operation_uuid' => (string) Str::uuid(),
            'idempotency_key' => $idempotencyKey,
            'server_key' => $record->server_key,
            'driver_key' => $record->driver_key,
            'driver_profile' => $record->driver_profile,
            'operation_type' => GameAccountOperationType::Reconstruct,
            'status' => $status,
            'external_account_id' => $record->external_account_id,
            'started_at' => $startedAt ?? now(),
        ]);
    }
}
