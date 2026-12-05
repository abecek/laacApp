<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameDriver\Contracts\GameDriverSchemaInspectorInterface;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\GameAccount\Contracts\GameAccountBulkReaderInterface;
use App\Domain\GameAccount\Contracts\GameAccountEmailUpdaterInterface;
use App\Domain\GameAccount\Contracts\GameAccountLookupInterface;
use App\Domain\GameAccount\Contracts\GameAccountPasswordUpdaterInterface;
use App\Domain\GameAccount\Contracts\GameAccountProvisionerInterface;
use App\Domain\GameAccount\GameAccountCursorData;
use App\Domain\GameAccount\GameAccountEmailChangeRequest;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountPasswordChangeRequest;
use App\Domain\GameAccount\GameAccountProvisioningCredentialState;
use App\Domain\GameAccount\GameAccountProvisioningRequest;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Contracts\GameDriver\GameDriverContractTestCase;
use Tests\Support\GameDriver\NekiroDeathSchemaFixture;

class TfsGameDriverAccountIntegrationTest extends GameDriverContractTestCase
{
    private string $gameDatabasePath;

    private string $vocationXmlPath;

    protected function setUp(): void
    {
        parent::setUp();

        $path = tempnam(sys_get_temp_dir(), 'laac-tfs-driver-');
        $this->assertIsString($path);
        $this->gameDatabasePath = $path;
        $vocationPath = tempnam(sys_get_temp_dir(), 'laac-tfs-vocations-');
        $this->assertIsString($vocationPath);
        $this->vocationXmlPath = $vocationPath;
        file_put_contents(
            $this->vocationXmlPath,
            '<vocations><vocation id="0" name="None" fromvoc="0"/></vocations>',
        );
        config()->set('game-vocations.profiles', [
            'nekiro-1.5-8.6' => ['catalog_path' => $this->vocationXmlPath, 'public_aliases' => []],
        ]);

        $connection = [
            'driver' => 'sqlite',
            'database' => $this->gameDatabasePath,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ];
        config()->set('database.connections.game', $connection);
        config()->set('database.connections.game_runtime', $connection + ['username' => 'runtime-test']);
        config()->set('game-account.enabled', true);
        config()->set('game-account.runtime_connection_name', 'game_runtime');
        config()->set('game-driver.driver', 'tfs');
        config()->set('game-driver.profile', 'nekiro-1.5-8.6');
        DB::purge('game');
        DB::purge('game_runtime');
        $this->createModernAccountsTable();
        $this->createNekiroPlayersTable();
        Schema::connection('game')->create('players_online', function (Blueprint $table): void {
            $table->integer('player_id')->primary();
        });
        NekiroDeathSchemaFixture::create(DB::connection('game'));
    }

    protected function tearDown(): void
    {
        app(DatabaseManager::class)->purge('game');
        app(DatabaseManager::class)->purge('game_runtime');

        if (isset($this->gameDatabasePath) && file_exists($this->gameDatabasePath)) {
            unlink($this->gameDatabasePath);
        }

        if (isset($this->vocationXmlPath) && file_exists($this->vocationXmlPath)) {
            unlink($this->vocationXmlPath);
        }

        parent::tearDown();
    }

    protected function driver(): GameDriverInterface
    {
        return app(ResolveActiveGameDriver::class)->resolve();
    }

    public function test_schema_check_identifies_the_compatible_profile(): void
    {
        $this->artisan('game:driver:schema-check')
            ->expectsOutputToContain('compatible')
            ->expectsOutputToContain('nekiro-1.5-8.6')
            ->assertSuccessful();
    }

    public function test_official_driver_declares_account_capabilities_and_validates_nekiro_schema(): void
    {
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $descriptor = $driver->descriptor();

        $this->assertSame('tfs', $descriptor->key);
        $this->assertSame('laac/tfs-game-driver', $descriptor->packageName);
        $this->assertSame('nekiro-1.5-8.6', $descriptor->profile);
        $this->assertTrue($descriptor->supports(GameDriverCapability::AccountLookup));
        $this->assertTrue($descriptor->supports(GameDriverCapability::AccountBulkRead));
        $this->assertTrue($descriptor->supports(GameDriverCapability::AccountCreate));
        $this->assertTrue($descriptor->supports(
            GameDriverCapability::AccountPendingEmailVerificationLoginBlock,
        ));
        $this->assertTrue($descriptor->supports(GameDriverCapability::AccountEmailChange));
        $this->assertTrue($descriptor->supports(GameDriverCapability::AccountPasswordChange));
        $this->assertInstanceOf(GameDriverSchemaInspectorInterface::class, $driver);
        $this->assertTrue($driver->inspectGameSchema()->compatible);
    }

    public function test_provisioning_never_claims_an_existing_row_or_stores_the_plain_password(): void
    {
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountProvisionerInterface::class, $driver);
        $request = new GameAccountProvisioningRequest(
            'NekiroKnight',
            'nekiro@example.com',
            'CorrectHorseBatteryStaple123!',
            'registration-1',
        );

        $first = $driver->provision($request);
        $account = DB::connection('game')->table('accounts')->where('id', $first->externalAccountId)->sole();

        $this->assertSame(1, DB::connection('game')->table('accounts')->count());
        $this->assertSame(sha1('CorrectHorseBatteryStaple123!'), $account->password);
        $this->assertNotSame('CorrectHorseBatteryStaple123!', $account->password);
        $this->assertGreaterThan(0, $account->creation);

        try {
            $driver->provision($request);
            $this->fail('A pre-existing engine account must not be claimed as a registration retry.');
        } catch (GameAccountOperationException $exception) {
            $this->assertSame(GameAccountFailureCategory::AccountNameTaken, $exception->failureCategory);
        }
    }

    public function test_email_and_password_updates_are_idempotent_and_lookup_uses_read_connection(): void
    {
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountProvisionerInterface::class, $driver);
        $this->assertInstanceOf(GameAccountEmailUpdaterInterface::class, $driver);
        $this->assertInstanceOf(GameAccountPasswordUpdaterInterface::class, $driver);
        $this->assertInstanceOf(GameAccountLookupInterface::class, $driver);
        $result = $driver->provision(new GameAccountProvisioningRequest(
            'CredentialKnight',
            'old@example.com',
            'OriginalPassword123!',
            'registration-2',
        ));

        $emailRequest = new GameAccountEmailChangeRequest(
            $result->externalAccountId,
            'new@example.com',
            'email-1',
        );
        $driver->updateGameAccountEmail($emailRequest);
        $driver->updateGameAccountEmail($emailRequest);
        $passwordRequest = new GameAccountPasswordChangeRequest(
            $result->externalAccountId,
            'ReplacementPassword123!',
            'password-1',
        );
        $driver->updateGameAccountPassword($passwordRequest);
        $driver->updateGameAccountPassword($passwordRequest);

        $record = $driver->findGameAccountByExternalId($result->externalAccountId);
        $account = DB::connection('game')->table('accounts')->where('id', $result->externalAccountId)->sole();
        $this->assertSame('new@example.com', $record->email);
        $this->assertSame('CredentialKnight', $record->nickname);
        $this->assertSame(sha1('ReplacementPassword123!'), $account->password);
    }

    public function test_pending_email_verification_uses_an_impossible_tfs_hash_until_activation(): void
    {
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountProvisionerInterface::class, $driver);
        $this->assertInstanceOf(GameAccountPasswordUpdaterInterface::class, $driver);
        $result = $driver->provision(new GameAccountProvisioningRequest(
            'PendingKnight',
            'pending@example.com',
            'OriginalPassword123!',
            'registration-pending',
            GameAccountProvisioningCredentialState::PendingEmailVerification,
        ));

        $pendingAccount = DB::connection('game')->table('accounts')->where('id', $result->externalAccountId)->sole();
        $this->assertSame(40, strlen((string) $pendingAccount->password));
        $this->assertStringStartsWith('!', (string) $pendingAccount->password);
        $this->assertDoesNotMatchRegularExpression('/^[0-9a-f]{40}$/', (string) $pendingAccount->password);

        $driver->updateGameAccountPassword(new GameAccountPasswordChangeRequest(
            $result->externalAccountId,
            'OriginalPassword123!',
            'activation-pending',
        ));

        $activeAccount = DB::connection('game')->table('accounts')->where('id', $result->externalAccountId)->sole();
        $this->assertSame(sha1('OriginalPassword123!'), $activeAccount->password);
    }

    public function test_conflicting_identity_is_rejected_without_overwriting_the_game_account(): void
    {
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountProvisionerInterface::class, $driver);
        $driver->provision(new GameAccountProvisioningRequest(
            'ExistingKnight',
            'existing@example.com',
            'OriginalPassword123!',
            'registration-3',
        ));

        try {
            $driver->provision(new GameAccountProvisioningRequest(
                'ExistingKnight',
                'attacker@example.com',
                'AttackerPassword123!',
                'registration-4',
            ));
            $this->fail('Expected the conflicting account name to be rejected.');
        } catch (GameAccountOperationException $exception) {
            $this->assertSame(GameAccountFailureCategory::AccountNameTaken, $exception->failureCategory);
        }

        $account = DB::connection('game')->table('accounts')->where('name', 'ExistingKnight')->sole();
        $this->assertSame('existing@example.com', $account->email);
        $this->assertSame(sha1('OriginalPassword123!'), $account->password);
    }

    public function test_existing_email_is_rejected_for_a_different_account_name(): void
    {
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountProvisionerInterface::class, $driver);
        $driver->provision(new GameAccountProvisioningRequest(
            'FirstKnight',
            'MixedCaseEmail@example.com',
            'OriginalPassword123!',
            'registration-email-1',
        ));

        try {
            $driver->provision(new GameAccountProvisioningRequest(
                'SecondKnight',
                'mixedcaseemail@example.com',
                'AttackerPassword123!',
                'registration-email-2',
            ));
            $this->fail('Expected the conflicting account email to be rejected.');
        } catch (GameAccountOperationException $exception) {
            $this->assertSame(GameAccountFailureCategory::EmailConflict, $exception->failureCategory);
        }

        $this->assertSame(1, DB::connection('game')->table('accounts')->count());
    }

    public function test_email_change_cannot_claim_another_game_accounts_email(): void
    {
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountProvisionerInterface::class, $driver);
        $this->assertInstanceOf(GameAccountEmailUpdaterInterface::class, $driver);
        $first = $driver->provision(new GameAccountProvisioningRequest(
            'FirstCredentialKnight',
            'first@example.com',
            'OriginalPassword123!',
            'registration-email-change-1',
        ));
        $driver->provision(new GameAccountProvisioningRequest(
            'SecondCredentialKnight',
            'Second@Example.com',
            'OriginalPassword123!',
            'registration-email-change-2',
        ));

        try {
            $driver->updateGameAccountEmail(new GameAccountEmailChangeRequest(
                $first->externalAccountId,
                'second@example.com',
                'email-conflict-1',
            ));
            $this->fail('Expected the conflicting account email change to be rejected.');
        } catch (GameAccountOperationException $exception) {
            $this->assertSame(GameAccountFailureCategory::EmailConflict, $exception->failureCategory);
        }

        $account = DB::connection('game')->table('accounts')->where('id', $first->externalAccountId)->sole();
        $this->assertSame('first@example.com', $account->email);
    }

    public function test_tfs_04_profile_uses_its_explicit_account_schema(): void
    {
        Schema::connection('game')->drop('accounts');
        $this->createTfs04AccountsTable();
        config()->set('game-driver.profile', 'tfs-0.4');

        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameDriverSchemaInspectorInterface::class, $driver);
        $issues = $driver->inspectGameSchema()->issueCodes;
        $this->assertNotContains('accounts.required_columns_missing', $issues);
        $this->assertContains('player_skills.required_columns_missing', $issues);
        $this->assertInstanceOf(GameAccountProvisionerInterface::class, $driver);
        $result = $driver->provision(new GameAccountProvisioningRequest(
            'LegacyKnight',
            'legacy@example.com',
            'LegacyPassword123!',
            'registration-legacy',
        ));

        $account = DB::connection('game')->table('accounts')->where('id', $result->externalAccountId)->sole();
        $this->assertSame('LegacyKnight', $account->name);
        $this->assertInstanceOf(GameAccountLookupInterface::class, $driver);
        foreach ([[3, 1000000, 1259200], [65535, 0, 4294967295], [0, 0, 0]] as [$days, $lastDay, $expiry]) {
            DB::connection('game')->table('accounts')->where('id', $account->id)
                ->update(['premdays' => $days, 'lastday' => $lastDay]);
            $this->assertSame($expiry, $driver->findGameAccountByExternalId($result->externalAccountId)?->premiumEndsAt);
        }
        $this->assertSame(sha1('LegacyPassword123!'), $account->password);
    }

    public function test_account_enumeration_pages_by_keyset_and_reports_a_terminal_batch(): void
    {
        $this->seedModernAccount(1, 'Alpha', 'alpha@example.com');
        $this->seedModernAccount(2, 'Bravo', 'bravo@example.com');
        $this->seedModernAccount(3, 'Charlie', 'charlie@example.com');

        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountBulkReaderInterface::class, $driver);

        $first = $driver->readGameAccountBulkBatch(null, 2);
        $this->assertSame(['1', '2'], array_map(
            static fn ($account): string => $account->externalAccountId,
            $first->accounts,
        ));
        $this->assertFalse($first->complete);
        $this->assertInstanceOf(GameAccountCursorData::class, $first->nextCursor);
        $this->assertSame('2', $first->nextCursor->value);

        $second = $driver->readGameAccountBulkBatch($first->nextCursor, 2);
        $this->assertSame(['3'], array_map(
            static fn ($account): string => $account->externalAccountId,
            $second->accounts,
        ));
        $this->assertTrue($second->complete);
        $this->assertNull($second->nextCursor);
    }

    public function test_nekiro_account_enumeration_treats_tutors_as_players_and_gamemasters_as_privileged(): void
    {
        $this->seedModernAccount(1, 'Player', 'player@example.com', type: 1);
        $this->seedModernAccount(2, 'Tutor', '', type: 2);
        $this->seedModernAccount(3, 'Senior Tutor', 'senior@example.com', type: 3);
        $this->seedModernAccount(4, 'Gamemaster', 'gm@example.com', type: 4);
        $this->seedModernAccount(5, 'Community Manager', 'cm@example.com', type: 5);
        $this->seedModernAccount(6, 'God', '  GOD@Example.COM  ', type: 6);

        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountBulkReaderInterface::class, $driver);
        $accounts = $driver->readGameAccountBulkBatch(null, 10)->accounts;

        $this->assertSame([false, false, false, true, true, true], array_column($accounts, 'privileged'));
        $this->assertSame('player@example.com', $accounts[0]->email);

        $this->assertNull($accounts[1]->email, 'A blank engine address must not look contactable.');

        $this->assertSame(
            '  GOD@Example.COM  ',
            $accounts[5]->email,
            'The driver must report the address verbatim so core owns normalization.',
        );
    }

    public function test_account_enumeration_maps_privilege_from_group_id_for_tfs_04_profile(): void
    {
        Schema::connection('game')->drop('accounts');
        $this->createTfs04AccountsTable();
        config()->set('game-driver.profile', 'tfs-0.4');
        DB::connection('game')->table('accounts')->insert([
            ['id' => 1, 'name' => 'Legacy', 'password' => '', 'email' => 'legacy@example.com', 'group_id' => 1],
            ['id' => 2, 'name' => 'LegacyGm', 'password' => '', 'email' => 'gm@example.com', 'group_id' => 3],
        ]);

        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountBulkReaderInterface::class, $driver);
        $accounts = $driver->readGameAccountBulkBatch(null, 10)->accounts;

        $this->assertFalse($accounts[0]->privileged);
        $this->assertTrue($accounts[1]->privileged);
    }

    public function test_account_enumeration_rejects_a_cursor_that_is_not_an_account_identifier(): void
    {
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameAccountBulkReaderInterface::class, $driver);

        try {
            $driver->readGameAccountBulkBatch(new GameAccountCursorData('not-an-id'), 10);
            $this->fail('Expected a malformed account cursor to be rejected.');
        } catch (GameAccountOperationException $exception) {
            $this->assertSame(GameAccountFailureCategory::DriverApiIncompatible, $exception->failureCategory);
        }
    }

    private function seedModernAccount(int $id, string $name, string $email, int $type = 1): void
    {
        DB::connection('game')->table('accounts')->insert([
            'id' => $id,
            'name' => $name,
            'password' => sha1('seeded'),
            'type' => $type,
            'email' => $email,
        ]);
    }

    private function createModernAccountsTable(): void
    {
        Schema::connection('game')->create('accounts', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 32)->unique();
            $table->string('password', 40);
            $table->string('secret')->default('');
            $table->integer('type')->default(1);
            $table->unsignedBigInteger('premium_ends_at')->default(0);
            // Real TFS schemas do not provide an email uniqueness constraint.
            $table->string('email');
            $table->unsignedBigInteger('creation')->default(0);
        });
    }

    private function createTfs04AccountsTable(): void
    {
        Schema::connection('game')->create('accounts', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 32)->unique();
            $table->string('password', 40);
            $table->integer('premdays')->default(0);
            $table->unsignedBigInteger('lastday')->default(0);
            $table->string('email');
            $table->integer('key')->default(0);
            $table->integer('blocked')->default(0);
            $table->integer('warnings')->default(0);
            $table->integer('group_id')->default(1);
        });
    }

    private function createNekiroPlayersTable(): void
    {
        Schema::connection('game')->create('players', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->integer('group_id')->default(1);
            $table->integer('account_id');
            $table->integer('level')->default(1);
            $table->unsignedBigInteger('experience')->default(0);
            $table->integer('vocation')->default(0);
            $table->integer('sex')->default(0);
            $table->unsignedBigInteger('lastlogin')->default(0);
            $table->unsignedBigInteger('lastlogout')->default(0);
            $table->bigInteger('deletion')->default(0);
            $table->integer('maglevel')->default(0);
            $table->unsignedBigInteger('manaspent')->default(0);
            foreach (['fist', 'club', 'sword', 'axe', 'dist', 'shielding', 'fishing'] as $skill) {
                $table->unsignedInteger('skill_'.$skill)->default(10);
                $table->unsignedBigInteger('skill_'.$skill.'_tries')->default(0);
            }
        });
    }
}
