<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroAccountBans;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NekiroAccountBansTest extends TestCase
{
    private Connection $source;

    private NekiroAccountBans $adapter;

    private ?string $disposableDatabase = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->configureDisposableSource();
        $this->source = DB::connection('ban_test_source');
        $schema = $this->source->getSchemaBuilder();
        $schema->create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->integer('type');
        });
        $schema->create('players', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->foreignId('account_id')->constrained('accounts');
            $table->integer('group_id');
        });
        $schema->create('account_bans', function (Blueprint $table): void {
            $table->foreignId('account_id')->primary()->constrained('accounts');
            $table->string('reason', 255);
            $table->bigInteger('banned_at');
            $table->bigInteger('expires_at');
            $table->foreignId('banned_by')->constrained('players');
        });
        $schema->create('account_ban_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts');
            $table->string('reason', 255);
            $table->bigInteger('banned_at');
            $table->bigInteger('expired_at');
            $table->foreignId('banned_by')->constrained('players');
        });
        $this->source->table('accounts')->insert([
            ['id' => 42, 'name' => 'TESTER', 'email' => 'test@example.com', 'type' => 1],
            ['id' => 99, 'name' => 'MODERATOR', 'email' => 'moderator@example.com', 'type' => 6],
        ]);
        $this->source->table('players')->insert([
            ['id' => 42, 'name' => 'Tester', 'account_id' => 42, 'group_id' => 1],
            ['id' => 99, 'name' => 'Game Moderator', 'account_id' => 99, 'group_id' => 6],
        ]);
        $this->adapter = new NekiroAccountBans;
    }

    protected function tearDown(): void
    {
        try {
            DB::purge('ban_test_source');
            if ($this->disposableDatabase !== null) {
                DB::connection('ban_admin_test')->statement('DROP DATABASE `'.$this->disposableDatabase.'`');
                DB::purge('ban_admin_test');
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_real_adapter_inserts_shortens_and_archives_lifted_bans(): void
    {
        $identity = new GameBanIdentity('42', 'tester', 'test@example.com');
        $ban = new GameBanRecord('42', "Quote ' and <markup>", now()->timestamp, 0, '99');
        $this->adapter->write($this->source, $identity, null, $ban);
        $this->assertSame($ban->fingerprint(), $this->adapter->current($this->source, '42')->fingerprint());
        $this->assertCount(1, $this->adapter->snapshot($this->source, now()->timestamp, 100));
        $shorter = new GameBanRecord('42', $ban->reason, $ban->bannedAt, now()->addHour()->timestamp, '99');
        $this->adapter->write($this->source, $identity, $ban, $shorter);
        $this->adapter->write($this->source, $identity, $shorter, null);
        $this->assertNull($this->adapter->current($this->source, '42'));
        $this->assertSame($ban->reason, $this->source->table('account_ban_history')->sole()->reason);
        $this->assertSame(now()->timestamp, $this->source->table('account_ban_history')->sole()->expired_at);
    }

    #[DataProvider('allowedRoles')]
    public function test_tutors_and_senior_tutors_are_ordinary_ban_targets(int $role): void
    {
        $this->source->table('accounts')->where('id', 42)->update(['type' => $role]);
        $this->source->table('players')->where('id', 42)->update(['group_id' => $role]);
        $this->writeNew();
        $this->assertNotNull($this->adapter->current($this->source, '42'));
    }

    public function test_history_reads_actual_end_and_moderator_without_using_planned_expiry(): void
    {
        $this->source->table('account_ban_history')->insert([
            'account_id' => 42, 'reason' => 'Historical', 'banned_at' => 100, 'expired_at' => 200, 'banned_by' => 99,
        ]);
        $rows = $this->adapter->history($this->source, 10);
        $this->assertCount(1, $rows);
        $this->assertSame(100, $rows[0]->ban->bannedAt);
        $this->assertSame(200, $rows[0]->endedAt);
        $this->assertSame('Game Moderator', $rows[0]->ban->moderatorName);
        $this->assertSame('42', $rows[0]->ban->accountId);
    }

    public static function allowedRoles(): array
    {
        return [[1], [2], [3]];
    }

    #[DataProvider('protectedRoles')]
    public function test_staff_account_or_character_is_protected(string $table, string $column): void
    {
        $this->source->table($table)->where('id', 42)->update([$column => 4]);
        $this->expectException(GameBanConflictException::class);
        $this->writeNew();
    }

    public static function protectedRoles(): array
    {
        return [['accounts', 'type'], ['players', 'group_id']];
    }

    public function test_missing_moderator_or_changed_identity_cannot_write_a_ban(): void
    {
        $this->source->table('accounts')->where('id', 42)->update(['email' => 'changed@example.com']);
        try {
            $this->writeNew();
            $this->fail('Expected identity rejection.');
        } catch (GameBanConflictException) {
            $this->assertNull($this->adapter->current($this->source, '42'));
        }
        $this->source->table('accounts')->where('id', 42)->update(['email' => 'test@example.com']);
        $this->source->table('players')->where('id', 99)->delete();
        $this->expectException(GameBanConflictException::class);
        $this->writeNew();
    }

    public function test_expired_row_is_not_replaced_due_to_tfs_asynchronous_cleanup(): void
    {
        $this->writeNew();
        $this->source->table('account_bans')->update(['expires_at' => now()->subMinute()->timestamp]);
        $this->assertCount(0, $this->adapter->snapshot($this->source, now()->timestamp, 100));
        $expired = $this->adapter->current($this->source, '42');
        $this->expectException(GameBanConflictException::class);
        $this->adapter->write($this->source, new GameBanIdentity('42', 'tester', 'test@example.com'), $expired, null);
    }

    public function test_failed_history_insert_rolls_back_lifting_the_current_ban(): void
    {
        $this->writeNew();
        $ban = $this->adapter->current($this->source, '42');
        $this->source->getSchemaBuilder()->drop('account_ban_history');
        try {
            $this->adapter->write($this->source, new GameBanIdentity('42', 'tester', 'test@example.com'), $ban, null);
            $this->fail('Expected history write failure.');
        } catch (QueryException) {
            $this->assertSame($ban->fingerprint(), $this->adapter->current($this->source, '42')->fingerprint());
        }
    }

    private function writeNew(): void
    {
        $this->adapter->write($this->source, new GameBanIdentity('42', 'tester', 'test@example.com'), null,
            new GameBanRecord('42', 'Reason', now()->timestamp, 0, '99'));
    }

    /** Use in-memory SQLite by default, or an explicitly opted-in, uniquely owned disposable MariaDB schema. */
    private function configureDisposableSource(): void
    {
        $settings = ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true];
        if (getenv('LAAC_TEST_MARIADB_BANS') === '1') {
            $settings = [
                'driver' => 'mysql', 'host' => getenv('LAAC_BANS_MARIADB_HOST') ?: 'app-db', 'port' => 3306,
                'username' => getenv('LAAC_BANS_MARIADB_USER') ?: 'root',
                'password' => getenv('LAAC_BANS_MARIADB_PASSWORD') ?: 'root',
                'database' => 'mysql', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '',
            ];
            config()->set('database.connections.ban_admin_test', $settings);
            $name = 'laac_ban_test_'.bin2hex(random_bytes(6));
            DB::connection('ban_admin_test')->statement('CREATE DATABASE `'.$name.'`');
            $this->disposableDatabase = $name;
            $settings['database'] = $name;
        }
        config()->set('database.connections.ban_test_source', $settings);
    }
}
