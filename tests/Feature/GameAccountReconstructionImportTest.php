<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameAccount\CreateGameAccountReconstructionToken;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\ImportExistingGameAccounts;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\GameAccount\GameAccountBatchData;
use App\Domain\GameAccount\GameAccountCursorData;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountImportRecordData;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GameAccount\FakeGameAccountImportDriver;
use Tests\Support\GameDriver\FakeGameDriver;
use Tests\TestCase;

class GameAccountReconstructionImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_classifies_every_eligibility_branch(): void
    {
        $existingUser = User::factory()->create(['email' => 'Taken@Example.com', 'nickname' => 'Takennick']);
        $linkedUser = User::factory()->create();
        UserGameAccountLink::query()->create([
            'user_id' => $linkedUser->getKey(),
            'server_key' => 'primary',
            'driver_key' => 'fake-accounts',
            'driver_profile' => 'fake-v1',
            'external_account_id' => '900',
            'status' => GameAccountLinkStatus::Active,
        ]);

        $driver = $this->driverWith([
            $this->account('1', 'Playable', 'player@example.com'),
            $this->account('2', 'Priv', 'gm@example.com', privileged: true),
            $this->account('3', 'Blankmail', null),
            $this->account('4', 'Shareda', 'shared@example.com'),
            $this->account('5', 'Sharedb', 'SHARED@example.com'),
            $this->account('6', 'Collides', 'taken@example.com'),
            $this->account('7', 'ab', 'short@example.com'),
            $this->account('8', 'Takennick', 'other@example.com'),
            $this->account('900', 'Linked', 'linked@example.com'),
        ]);

        $result = $this->app->make(ImportExistingGameAccounts::class)->import();

        $this->assertSame(9, $result->read);
        $this->assertSame(8, $result->created);
        $this->assertSame(1, $result->skippedAlreadyLinked);
        $this->assertSame(1, $result->ready);
        $this->assertSame(1, $result->excluded);
        $this->assertSame(1, $result->noContact);
        $this->assertSame(1, $result->skippedExistingUser);

        $this->assertStatus('1', GameAccountReconstructionStatus::Ready, null);
        $this->assertStatus('2', GameAccountReconstructionStatus::Excluded, null);
        $this->assertStatus('3', GameAccountReconstructionStatus::NoContact, null);
        $this->assertStatus('4', GameAccountReconstructionStatus::Conflict, GameAccountReconstructionConflict::DuplicateEmail);
        $this->assertStatus('5', GameAccountReconstructionStatus::Conflict, GameAccountReconstructionConflict::DuplicateEmail);
        $this->assertStatus('7', GameAccountReconstructionStatus::Conflict, GameAccountReconstructionConflict::NicknameInvalid);
        $this->assertStatus('8', GameAccountReconstructionStatus::Conflict, GameAccountReconstructionConflict::NicknameTaken);
        $this->assertDatabaseMissing('game_account_reconstructions', ['external_account_id' => '900']);

        $this->assertDatabaseMissing('game_account_reconstructions', ['external_account_id' => '6']);
        $this->assertSame('Taken@Example.com', $existingUser->refresh()->email);
    }

    public function test_case_only_duplicate_addresses_are_parked_together(): void
    {
        $driver = $this->driverWith([
            $this->account('1', 'Alphaone', '  Player@Example.COM '),
            $this->account('2', 'Alphatwo', 'player@example.com'),
        ]);

        $this->app->make(ImportExistingGameAccounts::class)->import();

        $this->assertStatus('1', GameAccountReconstructionStatus::Conflict, GameAccountReconstructionConflict::DuplicateEmail);
        $this->assertStatus('2', GameAccountReconstructionStatus::Conflict, GameAccountReconstructionConflict::DuplicateEmail);
        $this->assertSame(
            'player@example.com',
            $this->record('1')->email_normalized,
            'Duplicate detection must use one normalized form regardless of engine casing and padding.',
        );
    }

    public function test_repeated_import_keeps_terminal_records_and_clears_a_resolved_conflict(): void
    {
        $driver = $this->driverWith([
            $this->account('1', 'ab', 'first@example.com'),
            $this->account('2', 'Doneuser', 'done@example.com'),
            $this->account('3', 'Revokeduser', 'revoked@example.com'),
        ]);
        $this->app->make(ImportExistingGameAccounts::class)->import();

        $this->record('2')->forceFill([
            'status' => GameAccountReconstructionStatus::Completed,
            'completed_at' => now(),
        ])->save();
        $this->record('3')->forceFill([
            'status' => GameAccountReconstructionStatus::Revoked,
            'revoked_at' => now(),
        ])->save();

        // The operator renamed the invalid engine account, so the next sweep must clear its conflict.
        $driver->batches = [
            new GameAccountBatchData([
                $this->account('1', 'Renamed', 'first@example.com'),
                $this->account('2', 'Doneuser', 'done@example.com'),
                $this->account('3', 'Revokeduser', 'revoked@example.com'),
            ], null, true),
        ];
        $this->resetDriverCalls($driver);

        $result = $this->app->make(ImportExistingGameAccounts::class)->import();

        $this->assertSame(0, $result->created);
        $this->assertSame(1, $result->refreshed);
        $this->assertSame(2, $result->skippedTerminal);
        $this->assertStatus('1', GameAccountReconstructionStatus::Ready, null);
        $this->assertSame('Renamed', $this->record('1')->account_name);
        $this->assertStatus('2', GameAccountReconstructionStatus::Completed, null);
        $this->assertStatus('3', GameAccountReconstructionStatus::Revoked, null);
    }

    #[DataProvider('materialDeliveredAccountChangeProvider')]
    public function test_import_revokes_a_delivered_link_when_engine_owned_identity_data_changes(
        string $nickname,
        ?string $email,
        bool $privileged,
        GameAccountReconstructionStatus $expectedStatus,
    ): void {
        $record = $this->deliveredImportRecord();
        $token = $this->app->make(CreateGameAccountReconstructionToken::class)->create($record)->token;
        $this->driverWith([$this->account('42', $nickname, $email, $privileged)]);

        $this->app->make(ImportExistingGameAccounts::class)->import();

        $this->assertNotNull(
            $token->refresh()->revoked_at,
            'A link issued for different engine-owned identity data must no longer be usable.',
        );
        $this->assertSame($expectedStatus, $record->refresh()->status);
    }

    /**
     * @return array<string, array{string, string|null, bool, GameAccountReconstructionStatus}>
     */
    public static function materialDeliveredAccountChangeProvider(): array
    {
        return [
            'contact address changed' => [
                'Legacyplayer',
                'new-owner@example.com',
                false,
                GameAccountReconstructionStatus::Ready,
            ],
            'nickname changed' => [
                'Renamedplayer',
                'legacy@example.com',
                false,
                GameAccountReconstructionStatus::Ready,
            ],
            'account became privileged' => [
                'Legacyplayer',
                'legacy@example.com',
                true,
                GameAccountReconstructionStatus::Excluded,
            ],
        ];
    }

    public function test_import_does_not_mutate_identity_data_owned_by_an_in_flight_completion(): void
    {
        $record = $this->deliveredImportRecord();
        $record->forceFill(['status' => GameAccountReconstructionStatus::Completing])->save();
        $this->driverWith([$this->account('42', 'Renamedplayer', 'changed@example.com', true)]);

        $result = $this->app->make(ImportExistingGameAccounts::class)->import();

        $this->assertSame(1, $result->skippedLinkSent);
        $record->refresh();
        $this->assertSame(GameAccountReconstructionStatus::Completing, $record->status);
        $this->assertSame('Legacyplayer', $record->account_name);
        $this->assertSame('legacy@example.com', $record->email_normalized);
        $this->assertFalse($record->privileged);
    }

    public function test_dry_run_reports_classification_without_persisting_anything(): void
    {
        $this->driverWith([
            $this->account('1', 'Playable', 'player@example.com'),
            $this->account('2', 'Shareda', 'shared@example.com'),
            $this->account('3', 'Sharedb', 'shared@example.com'),
        ]);

        $result = $this->app->make(ImportExistingGameAccounts::class)->import(dryRun: true);

        $this->assertTrue($result->dryRun);
        $this->assertSame(3, $result->read);
        $this->assertSame(1, $result->ready);
        $this->assertSame(2, $result->conflicts);
        $this->assertSame(0, GameAccountReconstruction::query()->count());
    }

    public function test_unclassified_records_are_never_deliverable(): void
    {
        $this->assertFalse(GameAccountReconstructionStatus::Imported->isDeliverable());
        $this->assertTrue(GameAccountReconstructionStatus::Ready->isDeliverable());
        $this->assertTrue(GameAccountReconstructionStatus::Expired->isDeliverable());

        foreach ([
            GameAccountReconstructionStatus::Conflict,
            GameAccountReconstructionStatus::NoContact,
            GameAccountReconstructionStatus::Excluded,
            GameAccountReconstructionStatus::Completed,
            GameAccountReconstructionStatus::Revoked,
        ] as $status) {
            $this->assertFalse($status->isDeliverable());
        }
    }

    public function test_driver_without_the_enumeration_capability_fails_closed(): void
    {
        config()->set('game-account.enabled', true);
        config()->set('game-driver.driver', 'fake');
        config()->set('game-driver.profile', 'fake-v1');
        config()->set('game-driver.server_key', 'primary');
        $this->app->make(GameDriverRegistry::class)->register(
            'fake',
            static fn (string $profile): FakeGameDriver => new FakeGameDriver,
        );

        $this->expectImportFailure(GameAccountFailureCategory::CapabilityNotSupported);
    }

    public function test_disabled_integration_refuses_to_import(): void
    {
        $this->driverWith([$this->account('1', 'Playable', 'player@example.com')]);
        config()->set('game-account.enabled', false);

        $this->expectImportFailure(GameAccountFailureCategory::DriverDisabled);
        $operation = GameAccountOperation::query()->sole();
        $this->assertSame(GameAccountOperationStatus::Failed, $operation->status);
        $this->assertSame(GameAccountFailureCategory::DriverDisabled, $operation->failure_category);
    }

    public function test_repeated_enumeration_cursor_is_rejected(): void
    {
        $driver = $this->driverWith([]);
        $driver->batches = [
            new GameAccountBatchData(
                [$this->account('1', 'Playable', 'player@example.com')],
                new GameAccountCursorData('1'),
                false,
            ),
            new GameAccountBatchData(
                [$this->account('2', 'Another', 'another@example.com')],
                new GameAccountCursorData('1'),
                false,
            ),
        ];

        $this->expectImportFailure(GameAccountFailureCategory::DriverApiIncompatible);
    }

    public function test_oversized_batch_is_rejected(): void
    {
        config()->set('game-account.reconstruction.import_batch_size', 1);
        $driver = $this->driverWith([]);
        $driver->batches = [
            new GameAccountBatchData([
                $this->account('1', 'Playable', 'player@example.com'),
                $this->account('2', 'Another', 'another@example.com'),
            ], null, true),
        ];

        $this->expectImportFailure(GameAccountFailureCategory::DriverApiIncompatible);
    }

    public function test_successful_import_is_recorded_in_the_durable_operation_journal(): void
    {
        $this->driverWith([$this->account('1', 'Playable', 'player@example.com')]);

        $this->app->make(ImportExistingGameAccounts::class)->import();

        $operation = GameAccountOperation::query()->sole();
        $this->assertSame(GameAccountOperationType::Import, $operation->operation_type);
        $this->assertSame(GameAccountOperationStatus::Completed, $operation->status);
        $this->assertNotNull($operation->completed_at);
        $this->assertNotNull($operation->duration_ms);
    }

    public function test_dry_run_keeps_its_completed_journal_row_outside_the_preview_rollback(): void
    {
        $this->driverWith([$this->account('1', 'Playable', 'player@example.com')]);

        $result = $this->app->make(ImportExistingGameAccounts::class)->import(dryRun: true);

        $this->assertTrue($result->dryRun);
        $this->assertFalse(GameAccountReconstruction::query()->exists());
        $operation = GameAccountOperation::query()->sole();
        $this->assertSame(GameAccountOperationType::Import, $operation->operation_type);
        $this->assertSame(GameAccountOperationStatus::Completed, $operation->status);
    }

    public function test_failed_import_is_recorded_in_the_durable_operation_journal(): void
    {
        $driver = $this->driverWith([]);
        $driver->batches = [
            new GameAccountBatchData(
                [$this->account('1', 'Playable', 'player@example.com')],
                new GameAccountCursorData('repeated'),
                false,
            ),
            new GameAccountBatchData(
                [$this->account('2', 'Another', 'another@example.com')],
                new GameAccountCursorData('repeated'),
                false,
            ),
        ];

        try {
            $this->app->make(ImportExistingGameAccounts::class)->import();
            $this->fail('Expected the invalid cursor sequence to fail the import.');
        } catch (GameAccountOperationException $exception) {
            $this->assertSame(GameAccountFailureCategory::DriverApiIncompatible, $exception->failureCategory);
        }

        $operation = GameAccountOperation::query()->sole();
        $this->assertSame(GameAccountOperationType::Import, $operation->operation_type);
        $this->assertSame(GameAccountOperationStatus::Failed, $operation->status);
        $this->assertSame(GameAccountFailureCategory::DriverApiIncompatible, $operation->failure_category);
        $this->assertNotNull($operation->completed_at);
    }

    private function expectImportFailure(GameAccountFailureCategory $category): void
    {
        try {
            $this->app->make(ImportExistingGameAccounts::class)->import();
            $this->fail('Expected the import to fail closed.');
        } catch (GameAccountOperationException $exception) {
            $this->assertSame($category, $exception->failureCategory);
        }
    }

    /** @param list<GameAccountImportRecordData> $accounts */
    private function driverWith(array $accounts): FakeGameAccountImportDriver
    {
        config()->set('game-account.enabled', true);
        config()->set('database.connections.game_runtime.username', 'laac_runtime');
        config()->set('game-driver.driver', 'fake-accounts');
        config()->set('game-driver.profile', 'fake-v1');
        config()->set('game-driver.server_key', 'primary');

        $driver = new FakeGameAccountImportDriver;
        $driver->batches = [new GameAccountBatchData($accounts, null, true)];
        $this->app->make(GameDriverRegistry::class)->register(
            'fake-accounts',
            static fn (string $profile): FakeGameAccountImportDriver => $driver,
        );

        return $driver;
    }

    private function resetDriverCalls(FakeGameAccountImportDriver $driver): void
    {
        $reflection = new \ReflectionProperty($driver, 'call');
        $reflection->setValue($driver, 0);
    }

    private function account(
        string $id,
        string $nickname,
        ?string $email,
        bool $privileged = false,
    ): GameAccountImportRecordData {
        return new GameAccountImportRecordData($id, $nickname, $email, $privileged);
    }

    private function record(string $externalAccountId): GameAccountReconstruction
    {
        return GameAccountReconstruction::query()
            ->where('server_key', 'primary')
            ->where('external_account_id', $externalAccountId)
            ->sole();
    }

    private function deliveredImportRecord(): GameAccountReconstruction
    {
        return GameAccountReconstruction::query()->create([
            'server_key' => 'primary',
            'driver_key' => 'fake-accounts',
            'driver_profile' => 'fake-v1',
            'external_account_id' => '42',
            'account_name' => 'Legacyplayer',
            'account_name_normalized' => 'legacyplayer',
            'email' => 'legacy@example.com',
            'email_normalized' => 'legacy@example.com',
            'privileged' => false,
            'status' => GameAccountReconstructionStatus::LinkSent,
            'imported_at' => now(),
            'last_imported_at' => now(),
            'link_sent_at' => now(),
            'link_send_count' => 1,
        ]);
    }

    private function assertStatus(
        string $externalAccountId,
        GameAccountReconstructionStatus $status,
        ?GameAccountReconstructionConflict $conflict,
    ): void {
        $record = $this->record($externalAccountId);

        $this->assertSame($status, $record->status);
        $this->assertSame($conflict, $record->conflict_reason);
    }
}
