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
use Tests\Support\GameDriver\InstallsGuildRuntimeSql;
use Tests\TestCase;

/** Procedures are tested in a disposable schema, never in either configured application/game database. */
class GameBridgeMariaDbTest extends TestCase
{
    use InstallsGuildRuntimeSql;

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
                deletion INT DEFAULT 0)',
            'guilds (id INT PRIMARY KEY, ownerid INT, creationdata BIGINT)',
            'guild_ranks (id INT PRIMARY KEY, guild_id INT, level INT)',
            'guild_membership (player_id INT PRIMARY KEY, guild_id INT, rank_id INT, nick VARCHAR(255))',
            'guild_invites (player_id INT, guild_id INT)',
            'players_online (player_id INT PRIMARY KEY)',
            'account_bans (account_id INT PRIMARY KEY, expires_at BIGINT)',
            'guild_wars (id INT PRIMARY KEY, guild1 INT, guild2 INT, status INT, ended BIGINT)',
        ] as $definition) {
            $this->source->unprepared('CREATE TABLE '.$definition.' ENGINE=InnoDB');
        }
        $base = base_path('integrations/tfs/');
        $this->source->unprepared((string) file_get_contents($base.'shared/sql/001_bridge.sql'));
        $procedure = (string) file_get_contents($base.'shared/tfs-1.x/sql/002_guild_join.sql');
        $procedure = preg_replace('/^DELIMITER.*$/m', '', $procedure);
        $this->source->unprepared(str_replace('END$$', 'END', (string) $procedure));
        $ping = (string) file_get_contents($base.'shared/sql/003_ping.sql');
        $ping = preg_replace('/^DELIMITER.*$/m', '', $ping);
        $this->source->unprepared(str_replace('END$$', 'END', (string) $ping));
        $members = (string) file_get_contents($base.'shared/tfs-1.x/sql/004_guild_member_change.sql');
        $members = preg_replace('/^DELIMITER.*$/m', '', $members);
        $this->source->unprepared(str_replace('END$$', 'END', (string) $members));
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

    public function test_admission_removes_all_native_target_invites_but_replay_does_not_delete_new_data(): void
    {
        $this->source->table('guild_invites')->insert([
            ['player_id' => 20, 'guild_id' => 1], ['player_id' => 20, 'guild_id' => 2],
            ['player_id' => 10, 'guild_id' => 1],
        ]);
        $id = $this->command();
        $this->execute($id);
        $this->assertSame(0, $this->source->table('guild_invites')->where('player_id', 20)->count());
        $this->assertSame(1, $this->source->table('guild_invites')->where('player_id', 10)->count());
        $this->source->table('guild_invites')->insert(['player_id' => 20, 'guild_id' => 3]);
        $this->execute($id);
        $this->assertSame(1, $this->source->table('guild_invites')->where('player_id', 20)->count());
    }

    public function test_rival_guild_admission_is_rejected_after_first_commit_without_removing_membership(): void
    {
        $this->source->table('guilds')->insert(['id' => 2, 'ownerid' => 10, 'creationdata' => 1000]);
        $this->source->table('guild_ranks')->insert(['id' => 2, 'guild_id' => 2, 'level' => 1]);
        $first = $this->command();
        $second = $this->command(['guild_id' => '2']);
        $this->execute($first);
        $this->execute($second);
        $this->assertSame('already_member', $this->source->table('laac_bridge_commands')
            ->where('id', $second)->value('result_code'));
        $this->assertSame(1, (int) $this->source->table('guild_membership')->where('player_id', 20)->value('guild_id'));
        $this->assertSame(1, $this->source->table('guild_membership')->where('player_id', 20)->count());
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

    #[DataProvider('sourceRejections')]
    public function test_source_predicates_reject_without_partial_membership(
        string $condition,
        string $code,
        bool $runtime = false,
    ): void {
        $payload = [];
        match ($condition) {
            'online' => $this->source->table('players_online')->insert(['player_id' => 20]),
            'banned' => $this->source->table('account_bans')->insert(['account_id' => 2, 'expires_at' => 0]),
            'level' => $this->source->table('players')->where('id', 20)->update(['level' => 0]),
            'privileged' => $this->source->table('players')->where('id', 20)->update(['group_id' => 4]),
            'deleted' => $this->source->table('players')->where('id', 20)->update(['deletion' => 1700000000]),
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
        if ($runtime) {
            $this->installGuildRuntimeSql($this->source);
            $this->source->table('laac_bridge_commands')->where('id', $id)->update(['operation' => 'guild.join.v2']);
            $this->source->statement('CALL laac_bridge_guild_join_v2(?,?,?,?,?)', [$id, 'primary', 'test', 20, 1]);
        } else {
            $this->execute($id);
        }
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

    #[DataProvider('memberActions')]
    public function test_member_change_commits_once_and_replays_without_mutating_again(string $action): void
    {
        $this->memberFixtures();
        if ($action === 'demote') {
            $this->source->table('guild_membership')->where('player_id', 20)->update(['rank_id' => 2]);
        }
        $id = $this->memberCommand($action, ['expected_rank' => $action === 'demote' ? '2' : '1']);
        $this->memberCall($id);
        $this->assertSame('applied', $this->source->table('laac_bridge_commands')->where('id', $id)->value('state'));
        $before = (array) $this->source->table('guild_membership')->where('player_id', 20)->first();
        DB::purge('bridge_test');
        $this->source = DB::connection('bridge_test');
        $this->memberCall($id);
        $this->assertSame($before, (array) $this->source->table('guild_membership')->where('player_id', 20)->first());
        if (in_array($action, ['leave', 'kick'], true)) {
            $this->assertSame([], $before);
        } else {
            $this->assertSame($action === 'promote' ? 2 : 1, (int) $before['rank_id']);
        }
    }

    #[DataProvider('memberRejections')]
    public function test_member_change_rejects_stale_or_unauthorized_source_state(
        string $condition,
        string $code,
        bool $runtime = false,
    ): void {
        $this->memberFixtures();
        $overrides = [];
        match ($condition) {
            'online' => $this->source->table('players_online')->insert(['player_id' => 20]),
            'war' => $this->source->table('guild_wars')->insert([
                'id' => 1, 'guild1' => 1, 'guild2' => 2, 'status' => 1, 'ended' => 0]),
            'actor' => $overrides = ['actor_id' => '20', 'actor_account' => '2'],
            'ownership' => $this->source->table('players')->where('id', 20)->update(['account_id' => 1]),
            'rank' => $this->source->table('guild_membership')->where('player_id', 20)->update(['rank_id' => 2]),
            'leader' => $overrides = ['character_id' => '10', 'account_id' => '1', 'expected_rank' => '3'],
            'deletion' => $this->source->table('players')->where('id', 20)->update(['deletion' => 1]),
            'protected' => $this->source->table('players')->where('id', 20)->update(['group_id' => 4]),
            'banned' => $this->source->table('account_bans')->insert(['account_id' => 1, 'expires_at' => 0]),
            'malformed' => $overrides = ['character_id' => '20 OR 1=1'],
            'guild' => $this->source->table('guilds')->update(['creationdata' => 1234]),
            default => null,
        };
        $id = $this->memberCommand('kick', $overrides);
        if ($runtime) {
            $this->installGuildRuntimeSql($this->source);
            $this->source->table('laac_bridge_commands')->where('id', $id)->update(['operation' => 'guild.kick.v2']);
            $this->source->statement('CALL laac_bridge_guild_member_change_v2(?,?,?,?,?)',
                [$id, 'primary', 'test', $condition === 'leader' ? 10 : 20, 1]);
        } else {
            $this->memberCall($id, $condition === 'leader' ? 10 : 20);
        }
        $this->assertSame($code, $this->source->table('laac_bridge_commands')->where('id', $id)->value('result_code'));
        $this->assertSame(2, $this->source->table('guild_membership')->count());
    }

    public function test_member_write_error_rolls_back_and_keeps_command_queued_for_same_id_retry(): void
    {
        $this->memberFixtures();
        $id = $this->memberCommand('kick');
        $this->source->unprepared("CREATE TRIGGER deny_remove BEFORE DELETE ON guild_membership FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Injected removal failure'");
        try {
            $this->memberCall($id);
            $this->fail('Injected SQL error did not escape.');
        } catch (QueryException) {
            $this->assertSame('queued', $this->source->table('laac_bridge_commands')->where('id', $id)->value('state'));
            $this->assertSame(2, $this->source->table('guild_membership')->count());
        }
        $this->source->unprepared('DROP TRIGGER deny_remove');
        $this->memberCall($id);
        $this->assertSame('applied', $this->source->table('laac_bridge_commands')->where('id', $id)->value('state'));
    }

    public function test_vice_leader_can_remove_only_regular_members_and_banned_targets_can_still_be_removed(): void
    {
        $this->memberFixtures();
        $this->source->table('players')->insert(['id' => 30, 'account_id' => 1]);
        $this->source->table('guilds')->update(['ownerid' => 30]);
        $this->source->table('guild_membership')->where('player_id', 10)->update(['rank_id' => 2]);
        $this->source->table('guild_membership')->where('player_id', 20)->update(['rank_id' => 2]);
        $id = $this->memberCommand('kick', ['guild_owner' => '30', 'expected_rank' => '2']);
        $this->memberCall($id);
        $this->assertSame('authority_changed', (new DatabaseBridgeTransport($this->source))->result($id)['code']);
        $this->source->table('guild_membership')->where('player_id', 20)->update(['rank_id' => 1]);
        $this->source->table('account_bans')->insert(['account_id' => 2, 'expires_at' => 0]);
        $second = $this->memberCommand('kick', ['guild_owner' => '30']);
        $this->memberCall($second);
        $this->assertSame('applied', (new DatabaseBridgeTransport($this->source))->result($second)['state']);
    }

    public function test_member_operation_refuses_nested_transactions_and_expired_commands(): void
    {
        $this->memberFixtures();
        $id = $this->memberCommand('kick');
        $this->source->beginTransaction();
        try {
            $this->source->table('accounts')->insert(['id' => 3]);
            try {
                $this->memberCall($id);
                $this->fail('Nested member handler transaction was accepted.');
            } catch (QueryException) {
                $this->assertTrue($this->source->getPdo()->inTransaction());
                $this->assertTrue($this->source->table('accounts')->where('id', 3)->exists());
            }
        } finally {
            $this->source->rollBack();
        }
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['expires_at' => time() - 1]);
        $this->memberCall($id);
        $this->assertSame('expired', (new DatabaseBridgeTransport($this->source))->result($id)['code']);
        $this->assertSame(2, $this->source->table('guild_membership')->count());
    }

    public function test_rank_change_rejects_duplicate_destination_ranks_without_partial_mutation(): void
    {
        $this->memberFixtures();
        $this->source->table('guild_ranks')->insert(['id' => 4, 'guild_id' => 1, 'level' => 2]);
        $id = $this->memberCommand('promote');
        $this->memberCall($id);
        $this->assertSame('rank_invalid', (new DatabaseBridgeTransport($this->source))->result($id)['code']);
        $this->assertSame(1, (int) $this->source->table('guild_membership')->where('player_id', 20)->value('rank_id'));
    }

    /** @return list<array{string}> */
    public static function memberActions(): array
    {
        return [['leave'], ['kick'], ['promote'], ['demote']];
    }

    /** @return list<array{string, string, bool}> */
    public static function memberRejections(): array
    {
        $cases = [['online', 'character_online'], ['war', 'active_war'], ['actor', 'authority_changed'],
            ['ownership', 'ownership_changed'], ['rank', 'membership_changed'], ['leader', 'leader_protected'],
            ['deletion', 'character_ineligible'], ['protected', 'character_ineligible'], ['banned', 'banned'],
            ['malformed', 'invalid_payload'], ['guild', 'guild_changed']];

        return [...array_map(fn (array $case): array => [...$case, false], $cases),
            ...array_values(array_map(fn (array $case): array => [...$case, true],
                array_filter($cases, fn (array $case): bool => $case[0] !== 'online')))];
    }

    public function test_runtime_join_commits_evidence_but_not_success_and_replays_after_expiry(): void
    {
        $this->installGuildRuntimeSql($this->source);
        $id = $this->command();
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['operation' => 'guild.join.v2']);
        $this->source->table('players_online')->insert(['player_id' => 20]);
        $this->source->statement('CALL laac_bridge_guild_join_v2(?,?,?,?,?)', [$id, 'primary', 'test', 20, 1]);
        $this->assertSame('queued', $this->source->table('laac_bridge_commands')->value('state'));
        $this->assertSame('runtime_pending', $this->source->table('laac_bridge_commands')->value('result_code'));
        $this->assertNull($this->source->table('laac_bridge_commands')->value('completed_at'));
        $this->assertSame(1, $this->source->table('guild_membership')->count());
        $this->assertSame(1, $this->source->table('laac_bridge_guild_executions')->count());
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['expires_at' => time() - 100]);
        $this->source->statement('CALL laac_bridge_guild_join_v2(?,?,?,?,?)', [$id, 'primary', 'test', 20, 1]);
        $this->assertSame('runtime_pending', $this->source->table('laac_bridge_commands')->value('result_code'));
        $this->assertSame(1, $this->source->table('laac_bridge_guild_executions')->count());
        $this->assertSame(1, $this->source->table('laac_bridge_guild_notifications')->count());
    }

    #[DataProvider('memberActions')]
    public function test_runtime_changes_accept_online_targets_and_preserve_results(string $action): void
    {
        $this->installGuildRuntimeSql($this->source);
        $this->memberFixtures();
        if ($action === 'demote') {
            $this->source->table('guild_membership')->where('player_id', 20)->update(['rank_id' => 2]);
        }
        $id = $this->memberCommand($action, ['expected_rank' => $action === 'demote' ? '2' : '1']);
        $operation = $this->source->table('laac_bridge_commands')->where('id', $id)->value('operation');
        $this->source->table('laac_bridge_commands')->where('id', $id)->update([
            'operation' => str_replace('.v1', '.v2', $operation),
        ]);
        $this->source->table('players_online')->insert(['player_id' => 20]);
        $this->source->statement('CALL laac_bridge_guild_member_change_v2(?,?,?,?,?)',
            [$id, 'primary', 'test', 20, 1]);
        $this->assertSame('runtime_pending', $this->source->table('laac_bridge_commands')->value('result_code'));
        $this->assertSame($action, $this->source->table('laac_bridge_guild_executions')->value('action'));
        $this->assertSame(in_array($action, ['leave', 'kick'], true) ? 'member_removed' : 'rank_changed',
            $this->source->table('laac_bridge_guild_executions')->value('source_code'));
        $before = $this->source->table('guild_membership')->get()->toArray();
        $this->source->statement('CALL laac_bridge_guild_member_change_v2(?,?,?,?,?)',
            [$id, 'primary', 'test', 20, 1]);
        $this->assertEquals($before, $this->source->table('guild_membership')->get()->toArray());
        $this->assertSame(2, $this->source->table('laac_bridge_guild_notifications')->count());
    }

    public function test_runtime_evidence_and_notifications_roll_back_with_failed_business_sql(): void
    {
        $this->installGuildRuntimeSql($this->source);
        $id = $this->command();
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['operation' => 'guild.join.v2']);
        $this->source->unprepared("CREATE TRIGGER fail_runtime_join BEFORE INSERT ON guild_membership FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Injected write failure'");
        try {
            $this->source->statement('CALL laac_bridge_guild_join_v2(?,?,?,?,?)', [$id, 'primary', 'test', 20, 1]);
            $this->fail('A failed business write was not rolled back.');
        } catch (QueryException) {
            $this->assertSame(0, $this->source->table('laac_bridge_guild_executions')->count());
            $this->assertSame(0, $this->source->table('laac_bridge_guild_notifications')->count());
            $this->assertNull($this->source->table('laac_bridge_commands')->value('result_code'));
        }
    }

    /** @return list<array{string, string, bool}> */
    public static function sourceRejections(): array
    {
        $cases = [['online', 'character_online'], ['banned', 'banned'], ['level', 'character_ineligible'],
            ['privileged', 'character_ineligible'], ['deleted', 'character_ineligible'], ['guild', 'guild_changed'],
            ['premium', 'premium_required'], ['malformed', 'invalid_payload'], ['rank', 'rank_invalid'],
            ['capacity', 'guild_full'], ['actor', 'authority_changed'], ['expiry', 'expired']];

        return [...array_map(fn (array $case): array => [...$case, false], $cases),
            ...array_values(array_map(fn (array $case): array => [...$case, true],
                array_filter($cases, fn (array $case): bool => $case[0] !== 'online')))];
    }

    private function memberFixtures(): void
    {
        $this->source->table('guild_ranks')->insert([
            ['id' => 2, 'guild_id' => 1, 'level' => 2], ['id' => 3, 'guild_id' => 1, 'level' => 3],
        ]);
        $this->source->table('guild_membership')->insert([
            ['player_id' => 10, 'guild_id' => 1, 'rank_id' => 3, 'nick' => ''],
            ['player_id' => 20, 'guild_id' => 1, 'rank_id' => 1, 'nick' => ''],
        ]);
    }

    private function execute(string $id): void
    {
        $this->source->statement('CALL laac_bridge_guild_join_v1(?, ?, ?, ?, ?)', [$id, 'primary', 'test', 20, 1]);
    }

    /** @param array<string, string> $overrides */
    private function memberCommand(string $action, array $overrides = []): string
    {
        $id = (string) Str::ulid();
        $payload = json_encode(['action' => $action, 'character_id' => '20', 'account_id' => '2',
            'actor_id' => $action === 'leave' ? '20' : '10', 'actor_account' => $action === 'leave' ? '2' : '1',
            'guild_id' => '1', 'guild_created' => '1000', 'guild_owner' => '10', 'expected_rank' => '1',
            ...$overrides], JSON_THROW_ON_ERROR);
        $operation = match ($action) {
            'leave' => 'guild.leave.v1', 'kick' => 'guild.kick.v1', default => 'guild.rank.change.v1',
        };
        (new DatabaseBridgeTransport($this->source))->send(new GameBridgeCommandData(
            $id, 'primary', 'test', $operation, $payload, hash('sha256', $payload), time(), time() + 120,
        ));

        return $id;
    }

    private function memberCall(string $id, int $target = 20): void
    {
        $this->source->statement('CALL laac_bridge_guild_member_change_v1(?, ?, ?, ?, ?)',
            [$id, 'primary', 'test', $target, 1]);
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
