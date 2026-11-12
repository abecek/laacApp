<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Execute installed source SQL only in a fresh disposable database, never in the operator's game database. */
class AccountRuntimeMariaDbTest extends TestCase
{
    private Connection $source;

    private ?Connection $admin = null;

    private ?string $schemaName = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('LAAC_TEST_MARIADB_BRIDGE') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_BRIDGE=1 for disposable account runtime SQL tests.');
        }
        $this->schemaName = 'laac_runtime_test_'.bin2hex(random_bytes(6));
        $settings = ['driver' => 'mysql', 'host' => getenv('LAAC_BRIDGE_TEST_HOST') ?: 'app-db', 'port' => 3306,
            'username' => getenv('LAAC_BRIDGE_TEST_USER') ?: 'root',
            'password' => getenv('LAAC_BRIDGE_TEST_PASSWORD') ?: 'root', 'database' => 'mysql',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
        config()->set('database.connections.runtime_admin', $settings);
        $this->admin = DB::connection('runtime_admin');
        $this->admin->statement('CREATE DATABASE `'.$this->schemaName.'`');
        config()->set('database.connections.runtime_source', [...$settings, 'database' => $this->schemaName]);
        $this->source = DB::connection('runtime_source');
        foreach ([
            'accounts (id INT PRIMARY KEY, name VARCHAR(255), email VARCHAR(255), type INT)',
            'players (id INT PRIMARY KEY, account_id INT, name VARCHAR(255), group_id INT,
                deleted INT DEFAULT 0, deletion INT DEFAULT 0)',
            'account_bans (account_id INT PRIMARY KEY, reason VARCHAR(255), banned_at BIGINT,
                expires_at BIGINT, banned_by INT)',
            'account_ban_history (id INT AUTO_INCREMENT PRIMARY KEY, account_id INT, reason VARCHAR(255),
                banned_at BIGINT, expired_at BIGINT, banned_by INT)',
        ] as $definition) {
            $this->source->unprepared('CREATE TABLE '.$definition.' ENGINE=InnoDB');
        }
        $this->source->unprepared((string) file_get_contents(base_path('integrations/tfs/sql/001_bridge.sql')));
        $sql = (string) file_get_contents(base_path('integrations/tfs/nekiro-1.5-8.6/sql/006_account_runtime.sql'));
        $sql = preg_replace('/^DELIMITER.*$/m', '', $sql);
        $this->source->unprepared(str_replace('END$$', 'END', (string) $sql));
        $this->source->table('accounts')->insert([
            ['id' => 42, 'name' => 'TESTER', 'email' => 'test@example.com', 'type' => 1],
            ['id' => 99, 'name' => 'MODERATOR', 'email' => 'mod@example.com', 'type' => 6],
        ]);
        $this->source->table('players')->insert([
            ['id' => 10, 'account_id' => 42, 'name' => 'Test Knight', 'group_id' => 1],
            ['id' => 99, 'account_id' => 99, 'name' => 'Game Moderator', 'group_id' => 6],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('runtime_source');
        if ($this->admin !== null && $this->schemaName !== null) {
            $this->admin->statement('DROP DATABASE `'.$this->schemaName.'`');
        }
        DB::purge('runtime_admin');
        parent::tearDown();
    }

    public function test_impose_receipt_commits_with_ban_and_replay_never_rewrites_or_rejects_after_expiry(): void
    {
        $id = $this->command();
        $this->execute($id);
        $this->assertSame(1, $this->source->table('account_bans')->count());
        $this->assertSame('queued', $this->source->table('laac_bridge_commands')->value('state'));
        $this->assertSame('ban_committed', $this->source->table('laac_bridge_commands')->value('result_code'));
        $data = json_decode($this->source->table('laac_bridge_commands')->value('result_json'), true);
        $this->assertSame(1, $data['ban_committed']);
        $this->assertSame('pending', $data['enforcement']);
        $this->source->table('laac_bridge_commands')->update(['expires_at' => 1]);
        $this->source->table('account_bans')->delete();
        $this->execute($id);
        $this->assertSame(0, $this->source->table('account_bans')->count());
        $this->assertSame(1, $this->source->table('laac_bridge_account_executions')->count());
    }

    public function test_shorten_preserves_details_and_lift_archives_exactly_once(): void
    {
        $this->execute($this->command());
        $before = $this->ban();
        $after = [...$before, 'expires_at' => time() + 60];
        $shorten = $this->command('account.ban.shorten.v1', ['before' => $before, 'after' => $after]);
        $this->execute($shorten);
        $this->assertSame('ban_committed',
            $this->source->table('laac_bridge_commands')->where('id', $shorten)->value('result_code'));
        $this->assertSame($after, $this->ban());
        $this->assertSame('applied',
            $this->source->table('laac_bridge_commands')->where('id', $shorten)->value('state'));
        $lift = $this->command('account.ban.lift.v1', ['before' => $after, 'after' => null]);
        $this->execute($lift);
        $this->execute($lift);
        $this->assertSame(0, $this->source->table('account_bans')->count());
        $this->assertSame(1, $this->source->table('account_ban_history')->count());
        $this->assertSame($after['reason'], $this->source->table('account_ban_history')->value('reason'));
    }

    #[DataProvider('rejections')]
    public function test_unsafe_commands_reject_without_partial_source_writes(string $condition, string $code): void
    {
        $changes = match ($condition) {
            'identity' => ['email_hash' => hash('sha256', 'wrong')],
            'injection' => ['account_id' => '42 OR 1=1'],
            'negative' => ['after' => [...$this->desiredBan(), 'expires_at' => -1]],
            'reason' => ['after' => [...$this->desiredBan(), 'reason' => str_repeat('a', 256)]],
            'missing' => ['after' => ['banned_at' => time(), 'expires_at' => 0, 'banned_by' => '99']],
            'moderator' => ['after' => [...$this->desiredBan(), 'banned_by' => '10']],
            default => [],
        };
        $id = $this->command(payload: $changes);
        match ($condition) {
            'protected_account' => $this->source->table('accounts')->where('id', 42)->update(['type' => 4]),
            'protected_character' => $this->source->table('players')->where('id', 10)->update(['group_id' => 4]),
            'expired' => $this->source->table('laac_bridge_commands')->where('id', $id)->update(['expires_at' => 1]),
            'hash' => $this->source->table('laac_bridge_commands')->where('id', $id)->update(['payload_hash' => 'bad']),
            default => null,
        };
        $this->execute($id);
        $this->assertSame($code, $this->source->table('laac_bridge_commands')->where('id', $id)->value('result_code'));
        $this->assertSame(0, $this->source->table('account_bans')->count());
        $this->assertSame(0, $this->source->table('laac_bridge_account_executions')->count());
    }

    /** @return list<array{string, string}> */
    public static function rejections(): array
    {
        return [['identity', 'identity_changed'], ['injection', 'invalid_payload'], ['negative', 'invalid_payload'],
            ['reason', 'invalid_payload'], ['missing', 'invalid_payload'], ['moderator', 'moderator_invalid'],
            ['protected_account', 'account_protected'], ['protected_character', 'account_protected'],
            ['expired', 'expired'], ['hash', 'invalid_payload']];
    }

    public function test_wrong_scope_unknown_operations_and_nested_transaction_cannot_execute(): void
    {
        $id = $this->command();
        $this->source->statement("CALL laac_bridge_account_action_v1(?, 'wrong', 'nekiro-1.5-8.6')", [$id]);
        $this->assertSame(0, $this->source->table('account_bans')->count());
        $unknown = $this->command('sql.execute.v1');
        $this->execute($unknown);
        $this->assertSame(0, $this->source->table('account_bans')->count());
        $this->source->beginTransaction();
        try {
            $this->execute($id);
            $this->fail('A nested engine transaction must not be implicitly committed.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('standalone CALL', $exception->getMessage());
        } finally {
            $this->source->rollBack();
        }
    }

    public function test_receipt_failure_rolls_back_the_ban_and_preserves_the_queued_command(): void
    {
        $id = $this->command();
        $this->source->unprepared("CREATE TRIGGER deny_receipt BEFORE INSERT ON laac_bridge_account_executions
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Injected receipt failure'");
        try {
            $this->execute($id);
            $this->fail('An unrecorded mutation must not commit.');
        } catch (QueryException) {
            $this->assertSame(0, $this->source->table('account_bans')->count());
            $this->assertSame('queued', $this->source->table('laac_bridge_commands')->value('state'));
        }
    }

    public function test_manual_kick_prepares_only_the_exact_character_and_never_changes_bans(): void
    {
        $id = $this->command('character.kick.v1', ['character_id' => '10',
            'character_name_hash' => hash('sha256', 'test knight')]);
        $this->execute($id);
        $this->assertSame(10, (int) $this->source->table('laac_bridge_account_executions')->value('character_id'));
        $this->assertSame(0, $this->source->table('account_bans')->count());
        $other = $this->command('character.kick.v1', ['character_id' => '99',
            'character_name_hash' => hash('sha256', 'game moderator')]);
        $this->execute($other);
        $this->assertSame('character_changed_or_protected',
            $this->source->table('laac_bridge_commands')->where('id', $other)->value('result_code'));
    }

    /** @return array{reason: string, banned_at: int, expires_at: int, banned_by: string} */
    private function desiredBan(): array
    {
        return ['reason' => "Reason '; DELETE FROM players; --", 'banned_at' => time(),
            'expires_at' => time() + 3600, 'banned_by' => '99'];
    }

    /** @return array{reason: string, banned_at: int, expires_at: int, banned_by: string} */
    private function ban(): array
    {
        $row = $this->source->table('account_bans')->sole();

        return ['reason' => $row->reason, 'banned_at' => (int) $row->banned_at,
            'expires_at' => (int) $row->expires_at, 'banned_by' => (string) $row->banned_by];
    }

    /** @param array<string, mixed> $payload */
    private function command(string $operation = 'account.ban.impose.v1', array $payload = []): string
    {
        $id = (string) Str::ulid();
        $body = json_encode([...['account_id' => '42', 'name_hash' => hash('sha256', 'tester'),
            'email_hash' => hash('sha256', 'test@example.com'), 'before' => null, 'after' => $this->desiredBan()],
            ...$payload], JSON_THROW_ON_ERROR);
        $this->source->table('laac_bridge_commands')->insert(['id' => $id, 'protocol_version' => 1,
            'server_key' => 'primary', 'profile' => 'nekiro-1.5-8.6', 'operation' => $operation,
            'payload' => $body, 'payload_hash' => hash('sha256', $body), 'created_at' => time(),
            'expires_at' => time() + 120]);

        return $id;
    }

    private function execute(string $id): void
    {
        $this->source->statement("CALL laac_bridge_account_action_v1(?, 'primary', 'nekiro-1.5-8.6')", [$id]);
    }
}
