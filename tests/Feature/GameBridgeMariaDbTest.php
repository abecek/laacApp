<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\Data\GameBridgeCommandData;
use App\Domain\GameBridge\GameBridgeException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laac\TfsGameDriver\Bridge\DatabaseBridgeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Procedures are tested in a disposable schema, never in either configured application/game database. */
class GameBridgeMariaDbTest extends TestCase
{
    private Connection $source;

    private ?Connection $admin = null;

    private ?string $schemaName = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('LAAC_TEST_MARIADB_BRIDGE') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_BRIDGE=1 for disposable bridge SQL tests.');
        }
        $this->schemaName = 'laac_bridge_test_'.bin2hex(random_bytes(6));
        $settings = ['driver' => 'mysql', 'host' => getenv('LAAC_BRIDGE_TEST_HOST') ?: 'app-db', 'port' => 3306,
            'username' => getenv('LAAC_BRIDGE_TEST_USER') ?: 'root',
            'password' => getenv('LAAC_BRIDGE_TEST_PASSWORD') ?: 'root', 'database' => 'mysql',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
        config()->set('database.connections.bridge_test_admin', $settings);
        $this->admin = DB::connection('bridge_test_admin');
        $this->admin->statement('CREATE DATABASE `'.$this->schemaName.'`');
        config()->set('database.connections.bridge_test', [...$settings, 'database' => $this->schemaName]);
        $this->source = DB::connection('bridge_test');
        foreach ([
            'accounts (id INT PRIMARY KEY, premium_ends_at BIGINT NOT NULL DEFAULT 0)',
            'players (id INT PRIMARY KEY, account_id INT, level INT DEFAULT 25, group_id INT DEFAULT 1,
                deletion INT DEFAULT 0, deleted INT DEFAULT 0)',
            'guilds (id INT PRIMARY KEY, ownerid INT, creationdata BIGINT)',
            'guild_ranks (id INT PRIMARY KEY, guild_id INT, level INT)',
            'guild_membership (player_id INT PRIMARY KEY, guild_id INT, rank_id INT, nick VARCHAR(255))',
            'guild_invites (player_id INT, guild_id INT)',
            'players_online (player_id INT PRIMARY KEY)',
            'account_bans (account_id INT PRIMARY KEY, expires_at BIGINT)',
        ] as $definition) {
            $this->source->unprepared('CREATE TABLE '.$definition.' ENGINE=InnoDB');
        }
        $base = base_path('integrations/tfs/');
        $this->source->unprepared((string) file_get_contents($base.'sql/001_bridge.sql'));
        $procedure = (string) file_get_contents($base.'nekiro-1.5-8.6/sql/002_guild_join.sql');
        $procedure = preg_replace('/^DELIMITER.*$/m', '', $procedure);
        $this->source->unprepared(str_replace('END$$', 'END', (string) $procedure));
        $ping = (string) file_get_contents($base.'sql/003_ping.sql');
        $ping = preg_replace('/^DELIMITER.*$/m', '', $ping);
        $this->source->unprepared(str_replace('END$$', 'END', (string) $ping));
        $this->source->table('accounts')->insert([['id' => 1], ['id' => 2]]);
        $this->source->table('players')->insert([['id' => 10, 'account_id' => 1], ['id' => 20, 'account_id' => 2]]);
        $this->source->table('guilds')->insert(['id' => 1, 'ownerid' => 10, 'creationdata' => 1000]);
        $this->source->table('guild_ranks')->insert(['id' => 1, 'guild_id' => 1, 'level' => 1]);
    }

    protected function tearDown(): void
    {
        DB::purge('bridge_test');
        if ($this->admin !== null && $this->schemaName !== null) {
            $this->admin->statement('DROP DATABASE `'.$this->schemaName.'`');
        }
        DB::purge('bridge_test_admin');
        parent::tearDown();
    }

    public function test_single_call_commits_membership_and_result_and_replays_after_reconnection(): void
    {
        $id = $this->command();
        $this->execute($id);
        $this->assertSame('applied', $this->source->table('laac_bridge_commands')->value('state'));
        $this->assertSame(1, $this->source->table('guild_membership')->count());
        DB::purge('bridge_test');
        $this->source = DB::connection('bridge_test');
        $this->execute($id);
        $this->assertSame(1, $this->source->table('guild_membership')->count());
    }

    public function test_statement_failure_rolls_back_without_acknowledgement_and_retries_the_same_command(): void
    {
        $id = $this->command();
        $this->source->unprepared("CREATE TRIGGER fail_join BEFORE INSERT ON guild_membership FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Injected write failure'");
        try {
            $this->execute($id);
            $this->fail('SQL handler failure did not escape.');
        } catch (QueryException) {
            $this->assertSame(0, $this->source->table('guild_membership')->count());
            $this->assertSame('queued', $this->source->table('laac_bridge_commands')->value('state'));
        }
        $this->source->unprepared('DROP TRIGGER fail_join');
        $this->execute($id);
        $this->assertSame('applied', $this->source->table('laac_bridge_commands')->value('state'));
    }

    public function test_online_and_stale_ownership_are_rejected_without_membership_writes(): void
    {
        $id = $this->command();
        $this->source->statement('CALL laac_bridge_guild_join_v1(?, ?, ?, ?, ?)', [$id, 'primary', 'test', 20, 0]);
        $this->assertSame('character_online', $this->source->table('laac_bridge_commands')->value('result_code'));
        $this->source->table('players')->where('id', 20)->update(['account_id' => 1]);
        $second = $this->command();
        $this->execute($second);
        $this->assertSame('ownership_changed', $this->source->table('laac_bridge_commands')
            ->where('id', $second)->value('result_code'));
        $this->assertSame(0, $this->source->table('guild_membership')->count());
    }

    public function test_ping_acknowledges_once_without_mutating_game_tables(): void
    {
        $id = (string) Str::ulid();
        $transport = new DatabaseBridgeTransport($this->source);
        $transport->send(new GameBridgeCommandData($id, 'primary', 'test', 'bridge.ping.v1',
            '{}', hash('sha256', '{}'), time(), time() + 30));
        $call = fn () => $this->source->statement('CALL laac_bridge_ping_v1(?, ?, ?)', [$id, 'primary', 'test']);
        $call();
        $result = $transport->result($id);
        $this->assertSame('applied', $result['state']);
        $this->assertSame('pong', $result['code']);
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['expires_at' => time() - 1]);
        $call();
        $this->assertSame('pong', $transport->result($id)['code']);
        $this->assertSame(0, $this->source->table('guild_membership')->count());
        $this->assertSame(2, $this->source->table('players')->count());
    }

    public function test_ping_honors_scope_type_hash_expiry_and_caller_transaction(): void
    {
        $id = (string) Str::ulid();
        $transport = new DatabaseBridgeTransport($this->source);
        $transport->send(new GameBridgeCommandData($id, 'primary', 'test', 'bridge.ping.v1',
            '{}', hash('sha256', '{}'), time(), time() - 1));
        $this->source->statement('CALL laac_bridge_ping_v1(?, ?, ?)', [$id, 'other', 'test']);
        $this->assertSame('queued', $transport->result($id)['state']);
        $this->source->beginTransaction();
        try {
            $this->source->statement('CALL laac_bridge_ping_v1(?, ?, ?)', [$id, 'primary', 'test']);
            $this->fail('Ping ran inside another transaction.');
        } catch (QueryException) {
            $this->assertSame(1, (int) $this->source->selectOne('SELECT @@in_transaction AS active')->active);
        } finally {
            $this->source->rollBack();
        }
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['payload_hash' => str_repeat('0', 64)]);
        $this->source->statement('CALL laac_bridge_ping_v1(?, ?, ?)', [$id, 'primary', 'test']);
        $this->assertSame('queued', $transport->result($id)['state']);
        $this->source->table('laac_bridge_commands')->where('id', $id)
            ->update(['payload_hash' => hash('sha256', '{}'), 'operation' => 'guild.join.v1']);
        $this->source->statement('CALL laac_bridge_ping_v1(?, ?, ?)', [$id, 'primary', 'test']);
        $this->assertSame('queued', $transport->result($id)['state']);
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['operation' => 'bridge.ping.v1']);
        $this->source->statement('CALL laac_bridge_ping_v1(?, ?, ?)', [$id, 'primary', 'test']);
        $this->assertSame('expired', $transport->result($id)['code']);
    }

    private function execute(string $id): void
    {
        $this->source->statement('CALL laac_bridge_guild_join_v1(?, ?, ?, ?, ?)', [$id, 'primary', 'test', 20, 1]);
    }

    #[DataProvider('sourceRejections')]
    public function test_source_predicates_reject_without_partial_membership(string $condition, string $code): void
    {
        $payload = [];
        match ($condition) {
            'online' => $this->source->table('players_online')->insert(['player_id' => 20]),
            'banned' => $this->source->table('account_bans')->insert(['account_id' => 2, 'expires_at' => 0]),
            'level' => $this->source->table('players')->where('id', 20)->update(['level' => 0]),
            'privileged' => $this->source->table('players')->where('id', 20)->update(['group_id' => 4]),
            'deleted' => $this->source->table('players')->where('id', 20)->update(['deleted' => 1]),
            'guild' => $this->source->table('guilds')->update(['creationdata' => 2000]),
            'premium' => $payload = ['premium_required' => true],
            'malformed' => $payload = ['character_id' => '20 OR 1=1'],
            'rank' => $this->source->table('guild_ranks')->delete(),
            'capacity' => $this->source->table('guild_membership')->insert(
                ['player_id' => 10, 'guild_id' => 1, 'rank_id' => 1, 'nick' => '']),
            'actor' => $payload = ['authority' => 'officer', 'actor_id' => '10', 'actor_account' => '2'],
            default => null,
        };
        if ($condition === 'capacity') {
            $payload['maximum_members'] = 1;
        }
        $id = $this->command($payload, $condition === 'expiry' ? -1 : 120);
        $this->execute($id);
        $this->assertSame('rejected', $this->source->table('laac_bridge_commands')->where('id', $id)->value('state'));
        $this->assertSame($code, $this->source->table('laac_bridge_commands')->where('id', $id)->value('result_code'));
        $this->assertFalse($this->source->table('guild_membership')->where('player_id', 20)->exists());
    }

    public function test_transport_retries_identical_bytes_but_rejects_a_conflicting_duplicate(): void
    {
        $id = $this->command();
        $row = $this->source->table('laac_bridge_commands')->where('id', $id)->sole();
        $transport = new DatabaseBridgeTransport($this->source);
        $transport->send(new GameBridgeCommandData($id, 'primary', 'test', 'guild.join.v1',
            $row->payload, $row->payload_hash, $row->created_at, $row->expires_at));
        $this->assertSame(1, $this->source->table('laac_bridge_commands')->count());
        $this->expectException(GameBridgeException::class);
        $transport->send(new GameBridgeCommandData($id, 'other', 'test', 'guild.join.v1',
            $row->payload, $row->payload_hash, $row->created_at, $row->expires_at));
    }

    public function test_procedure_refuses_nontransactional_tables_before_writing(): void
    {
        $id = $this->command();
        $this->source->unprepared('ALTER TABLE guild_membership ENGINE=MyISAM');
        try {
            $this->execute($id);
            $this->fail('A nontransactional source table was accepted.');
        } catch (QueryException) {
            $this->assertSame('queued', $this->source->table('laac_bridge_commands')->value('state'));
            $this->assertSame(0, $this->source->table('guild_membership')->count());
        }
    }

    public function test_procedure_does_not_commit_or_rollback_an_existing_caller_transaction(): void
    {
        $id = $this->command();
        $this->source->beginTransaction();
        try {
            $this->source->table('accounts')->insert(['id' => 3]);
            try {
                $this->execute($id);
                $this->fail('A nested handler transaction was accepted.');
            } catch (QueryException) {
                $this->assertTrue($this->source->getPdo()->inTransaction());
                $this->assertTrue($this->source->table('accounts')->where('id', 3)->exists());
            }
        } finally {
            $this->source->rollBack();
        }
        $this->assertFalse($this->source->table('accounts')->where('id', 3)->exists());
        $this->assertSame('queued', $this->source->table('laac_bridge_commands')->value('state'));
    }

    /** @return list<array{string, string}> */
    public static function sourceRejections(): array
    {
        return [['online', 'character_online'], ['banned', 'banned'], ['level', 'character_ineligible'],
            ['privileged', 'character_ineligible'], ['deleted', 'character_ineligible'], ['guild', 'guild_changed'],
            ['premium', 'premium_required'], ['malformed', 'invalid_payload'], ['rank', 'rank_invalid'],
            ['capacity', 'guild_full'], ['actor', 'authority_changed'], ['expiry', 'expired']];
    }

    /** @param array<string, mixed> $overrides */
    private function command(array $overrides = [], int $ttl = 120): string
    {
        $id = (string) Str::ulid();
        $payload = json_encode(['character_id' => '20', 'account_id' => '2', 'guild_id' => '1',
            'guild_created' => '1000', 'actor_id' => '20', 'actor_account' => '2', 'authority' => 'owner',
            'minimum_level' => 1, 'maximum_members' => 250, 'premium_required' => false, ...$overrides],
            JSON_THROW_ON_ERROR);
        $this->source->table('laac_bridge_commands')->insert(['id' => $id, 'server_key' => 'primary',
            'profile' => 'test', 'protocol_version' => 1, 'operation' => 'guild.join.v1', 'payload' => $payload,
            'payload_hash' => hash('sha256', $payload), 'created_at' => time(), 'expires_at' => time() + $ttl]);

        return $id;
    }
}
