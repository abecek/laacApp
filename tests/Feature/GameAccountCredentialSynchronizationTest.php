<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Auth\ConfirmPublicUserEmailChange;
use App\Application\Auth\ConfirmPublicUserPasswordChange;
use App\Application\Auth\CreatePasswordChangeToken;
use App\Application\Auth\CreatePasswordResetToken;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Account\EmailChangeMethod;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\Contracts\GameAccountEmailUpdaterInterface;
use App\Domain\GameAccount\Contracts\GameAccountLookupInterface;
use App\Domain\GameAccount\Contracts\GameAccountPasswordUpdaterInterface;
use App\Domain\GameAccount\GameAccountEmailChangeRequest;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Domain\GameAccount\GameAccountPasswordChangeRequest;
use App\Domain\GameAccount\GameAccountRecordData;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Livewire\Public\Auth\PasswordChangeForm;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserPasswordChangeToken;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class GameAccountCredentialSynchronizationTest extends TestCase
{
    use RefreshDatabase;

    private RecordingLinkedAccountDriver $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new RecordingLinkedAccountDriver;
        config()->set('game-account.enabled', true);
        config()->set('database.connections.game_runtime.username', 'runtime-test');
        config()->set('game-driver.driver', 'linked-account-test');
        config()->set('game-driver.profile', 'linked-account-test-v1');
        config()->set('game-driver.server_key', 'primary');
        app(GameDriverRegistry::class)->register(
            'linked-account-test',
            fn (string $profile): GameDriverInterface => $this->driver,
        );
    }

    public function test_confirmed_password_change_updates_both_identities_without_persisting_plaintext(): void
    {
        Notification::fake();
        $user = $this->linkedUser('PasswordKnight', 'password@example.com', '501');
        $token = app(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ReplacementPassword123!'),
        );

        app(ConfirmPublicUserPasswordChange::class)->confirm(
            $user,
            $token->rawToken,
            'ReplacementPassword123!',
            request(),
        );

        $operation = GameAccountOperation::query()->sole();
        $this->assertSame('ReplacementPassword123!', $this->driver->passwordRequest?->plainPassword);
        $this->assertTrue(Hash::check('ReplacementPassword123!', $user->refresh()->password));
        $this->assertSame(GameAccountOperationType::ChangePassword, $operation->operation_type);
        $this->assertSame(GameAccountOperationStatus::Completed, $operation->status);
        $this->assertStringNotContainsString(
            'ReplacementPassword123!',
            json_encode($operation->getAttributes(), JSON_THROW_ON_ERROR),
        );
    }

    public function test_confirmed_email_change_updates_the_linked_engine_before_laac_commits(): void
    {
        Notification::fake();
        $user = $this->linkedUser('EmailKnight', 'old@example.com', '502');
        $rawToken = bin2hex(random_bytes(32));
        $securityToken = bin2hex(random_bytes(32));
        $request = UserEmailChangeRequest::query()->create([
            'user_id' => $user->getKey(),
            'method' => EmailChangeMethod::AccountAction,
            'old_email' => 'old@example.com',
            'new_email' => 'new@example.com',
            'confirmation_token_hash' => hash('sha256', $rawToken),
            'security_token_hash' => hash('sha256', $securityToken),
            'security_token_ciphertext' => app(Encrypter::class)->encryptString($securityToken),
            'status' => EmailChangeRequestStatus::Pending,
            'requested_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        app(ConfirmPublicUserEmailChange::class)->confirm($request, $rawToken);

        $operation = GameAccountOperation::query()->sole();
        $this->assertSame('new@example.com', $this->driver->emailRequest?->email);
        $this->assertSame('new@example.com', $user->refresh()->email);
        $this->assertSame(GameAccountOperationType::ChangeEmail, $operation->operation_type);
        $this->assertSame(GameAccountOperationStatus::Completed, $operation->status);
    }

    public function test_password_reset_renders_a_safe_error_when_game_database_is_unavailable(): void
    {
        Notification::fake();
        $user = $this->linkedUser('ResetFailureKnight', 'reset-failure@example.com', '504');
        $token = app(CreatePasswordResetToken::class)->create($user);
        $this->driver->failureCategory = GameAccountFailureCategory::SourceUnavailable;

        $this->post(route('password.update', [$user, $token->rawToken]), [
            'password' => 'ReplacementPassword123!',
            'password_confirmation' => 'ReplacementPassword123!',
        ])
            ->assertOk()
            ->assertSee('Unable to reset the password right now.');

        $this->assertTrue(Hash::check('OriginalPassword123!', $user->refresh()->password));
        $this->assertNull($token->token->refresh()->used_at);
    }

    public function test_password_change_request_is_blocked_before_mail_when_enabled_integration_has_no_link(): void
    {
        Notification::fake();
        $user = $this->linkedUser('WrongServerKnight', 'unlinked-request@example.com', '505');
        config()->set('game-driver.server_key', 'server-without-link');
        $this->actingAs($user);

        Livewire::test(PasswordChangeForm::class)
            ->set('currentPassword', 'OriginalPassword123!')
            ->set('password', 'ReplacementPassword123!')
            ->set('passwordConfirmation', 'ReplacementPassword123!')
            ->call('requestPasswordChange')
            ->assertSet(
                'errorMessage',
                'Password changes are unavailable because this account is not linked to the configured game server.',
            );

        $this->assertFalse(UserPasswordChangeToken::query()->where('user_id', $user->getKey())->exists());
        Notification::assertNothingSent();
    }

    public function test_password_confirmation_fails_closed_if_the_game_account_link_is_missing(): void
    {
        Notification::fake();
        $user = $this->linkedUser('RemovedLinkKnight', 'unlinked-confirmation@example.com', '506');
        $token = app(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ReplacementPassword123!'),
        );
        $user->gameAccountLinks()->delete();

        $this->post(route('account.password.confirm', [$user, $token->rawToken]), [
            'password' => 'ReplacementPassword123!',
        ])
            ->assertOk()
            ->assertSee('Unable to confirm the password change right now.');

        $this->assertTrue(Hash::check('OriginalPassword123!', $user->refresh()->password));
        $this->assertNull($token->token->refresh()->used_at);
        $this->assertFalse(GameAccountOperation::query()->exists());
    }

    public function test_explicitly_disabled_integration_allows_laac_only_password_confirmation(): void
    {
        Notification::fake();
        config()->set('game-account.enabled', false);
        $user = User::factory()->create([
            'email' => 'laac-only-password@example.com',
            'password' => Hash::make('OriginalPassword123!'),
        ]);
        $token = app(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ReplacementPassword123!'),
        );

        app(ConfirmPublicUserPasswordChange::class)->confirm(
            $user,
            $token->rawToken,
            'ReplacementPassword123!',
            request(),
        );

        $this->assertTrue(Hash::check('ReplacementPassword123!', $user->refresh()->password));
        $this->assertNotNull($token->token->refresh()->used_at);
        $this->assertFalse(GameAccountOperation::query()->exists());
    }

    public function test_reconciliation_marks_identity_drift_without_overwriting_either_database(): void
    {
        $user = $this->linkedUser('DriftKnight', 'laac@example.com', '503');
        $this->driver->recordsById['503'] = new GameAccountRecordData(
            '503',
            'DriftKnight',
            'changed-in-game@example.com',
        );

        $this->artisan('game:accounts:reconcile')
            ->expectsOutputToContain('Requires attention')
            ->assertFailed();

        $link = $user->gameAccountLinks()->sole();
        $this->assertSame(GameAccountLinkStatus::ReconciliationRequired, $link->status);
        $this->assertNotNull($link->last_reconciled_at);
        $this->assertSame('laac@example.com', $user->refresh()->email);
        $gameRecord = $this->driver->recordsById['503'] ?? null;
        $this->assertInstanceOf(GameAccountRecordData::class, $gameRecord);
        $this->assertSame('changed-in-game@example.com', $gameRecord->email);
    }

    public function test_reconciliation_preserves_an_expiry_changed_during_the_source_lookup(): void
    {
        $user = $this->linkedUser('PremiumKnight', 'premium@example.com', '504');
        $link = $user->gameAccountLinks()->sole();
        $expiry = now()->addDays(3)->timestamp;
        $this->driver->readAccount = function () use ($link, $expiry): GameAccountRecordData {
            $link->update(['premium_ends_at' => $expiry]);

            return new GameAccountRecordData('504', 'PremiumKnight', 'premium@example.com', 0);
        };

        $this->artisan('game:accounts:reconcile')->assertSuccessful();
        $this->assertSame($expiry, $link->refresh()->premium_ends_at);

        $this->driver->readAccount = null;
        $this->driver->recordsById['504'] = new GameAccountRecordData(
            '504',
            'PremiumKnight',
            'premium@example.com',
            0,
        );
        $this->artisan('game:accounts:reconcile')->assertSuccessful();
        $this->assertSame(0, $link->refresh()->premium_ends_at);
    }

    private function linkedUser(string $nickname, string $email, string $externalAccountId): User
    {
        $user = User::factory()->create([
            'nickname' => $nickname,
            'email' => $email,
            'email_verified_at' => now(),
            'status' => PublicUserStatus::Active,
            'password' => Hash::make('OriginalPassword123!'),
        ]);
        UserGameAccountLink::query()->create([
            'user_id' => $user->getKey(),
            'server_key' => 'primary',
            'driver_key' => 'linked-account-test',
            'driver_profile' => 'linked-account-test-v1',
            'external_account_id' => $externalAccountId,
            'status' => GameAccountLinkStatus::Active,
            'last_reconciled_at' => now()->subHour(),
        ]);
        $this->driver->recordsById[$externalAccountId] = new GameAccountRecordData(
            $externalAccountId,
            $nickname,
            $email,
        );

        return $user;
    }
}

final class RecordingLinkedAccountDriver implements GameAccountEmailUpdaterInterface, GameAccountLookupInterface, GameAccountPasswordUpdaterInterface, GameDriverInterface
{
    public ?GameAccountFailureCategory $failureCategory = null;

    public ?GameAccountEmailChangeRequest $emailRequest = null;

    public ?GameAccountPasswordChangeRequest $passwordRequest = null;

    /** @var (Closure(): GameAccountRecordData)|null */
    public ?Closure $readAccount = null;

    /** @var array<int|string, GameAccountRecordData> */
    public array $recordsById = [];

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor(
            'linked-account-test',
            'Linked account test driver',
            'tests/linked-account-driver',
            '1.0.0',
            GameDriverApiVersion::CURRENT,
            'linked-account-test-v1',
            [
                GameDriverCapability::AccountLookup,
                GameDriverCapability::AccountEmailChange,
                GameDriverCapability::AccountPasswordChange,
            ],
        );
    }

    public function updateGameAccountEmail(GameAccountEmailChangeRequest $request): void
    {
        $this->failWhenConfigured();
        $this->emailRequest = $request;
        $record = $this->recordsById[$request->externalAccountId] ?? null;

        if ($record instanceof GameAccountRecordData) {
            $this->recordsById[$request->externalAccountId] = new GameAccountRecordData(
                $record->externalAccountId,
                $record->nickname,
                $request->email,
            );
        }
    }

    public function updateGameAccountPassword(GameAccountPasswordChangeRequest $request): void
    {
        $this->failWhenConfigured();
        $this->passwordRequest = $request;
    }

    public function findGameAccountByExternalId(string $externalAccountId): ?GameAccountRecordData
    {
        return $this->readAccount?->__invoke() ?? $this->recordsById[$externalAccountId] ?? null;
    }

    public function findGameAccountByNickname(string $nickname): ?GameAccountRecordData
    {
        foreach ($this->recordsById as $record) {
            if ($record->nickname === $nickname) {
                return $record;
            }
        }

        return null;
    }

    private function failWhenConfigured(): void
    {
        if ($this->failureCategory instanceof GameAccountFailureCategory) {
            throw new GameAccountOperationException($this->failureCategory, 'Controlled credential update failure.');
        }
    }
}
