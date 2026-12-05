<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameGuild\War\GuildWarConfiguration;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\GameDriver\InstallsGuildRuntimeSql;
use Tests\TestCase;

/** All source DDL and mutations run in a randomly named disposable database, never the operator database. */
class GuildWarSqlMariaDbTest extends TestCase
{
    use InstallsGuildRuntimeSql;

    private Connection $source;

    private ?Connection $admin = null;

    private ?string $schemaName = null;

    /** @var array<string, array<string, mixed>> Frozen exactly once per simulated engine event. */
    private array $deathContexts = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('LAAC_TEST_MARIADB_BRIDGE') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_BRIDGE=1 for isolated war SQL tests.');
        }
        $this->schemaName = 'laac_war_test_'.bin2hex(random_bytes(6));
        $settings = ['driver' => 'mysql', 'host' => getenv('LAAC_BRIDGE_TEST_HOST') ?: 'app-db', 'port' => 3306,
            'username' => getenv('LAAC_BRIDGE_TEST_USER') ?: 'root',
            'password' => getenv('LAAC_BRIDGE_TEST_PASSWORD') ?: 'root', 'database' => 'mysql',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
        config()->set('database.connections.war_admin', $settings);
        $this->admin = DB::connection('war_admin');
        $this->admin->statement('CREATE DATABASE `'.$this->schemaName.'`');
        config()->set('database.connections.war_source', [...$settings, 'database' => $this->schemaName]);
        $this->source = DB::connection('war_source');
        foreach ([
            'accounts (id INT PRIMARY KEY)',
            'players (id INT PRIMARY KEY,account_id INT,name VARCHAR(255),group_id INT DEFAULT 1,
                level INT DEFAULT 25,deletion INT DEFAULT 0)',
            'guilds (id INT PRIMARY KEY,ownerid INT,creationdata BIGINT,name VARCHAR(255))',
            'guild_ranks (id INT PRIMARY KEY,guild_id INT,level INT,name VARCHAR(255))',
            'guild_membership (player_id INT PRIMARY KEY,guild_id INT,rank_id INT,nick VARCHAR(255))',
            'guild_invites (player_id INT,guild_id INT)',
            'players_online (player_id INT PRIMARY KEY)',
            'account_bans (account_id INT PRIMARY KEY,expires_at BIGINT)',
            'guild_wars (id INT AUTO_INCREMENT PRIMARY KEY,guild1 INT,guild2 INT,name1 VARCHAR(255),
                name2 VARCHAR(255),status INT,started BIGINT,ended BIGINT)',
            'guildwar_kills (id INT AUTO_INCREMENT PRIMARY KEY,killer VARCHAR(255),target VARCHAR(255),
                killerguild INT,targetguild INT,warid INT,time BIGINT)',
        ] as $definition) {
            $this->source->unprepared('CREATE TABLE '.$definition.' ENGINE=InnoDB');
        }
        $this->source->unprepared((string) file_get_contents(base_path('integrations/tfs/shared/sql/001_bridge.sql')));
        $this->installGuildRuntimeSql($this->source);
        $this->installWars();
        $this->source->table('accounts')->insert([['id' => 1], ['id' => 2]]);
        $this->source->table('players')->insert([
            ['id' => 10, 'account_id' => 1, 'name' => 'Aggressor'],
            ['id' => 20, 'account_id' => 2, 'name' => 'Defender'],
        ]);
        $this->source->table('guilds')->insert([
            ['id' => 1, 'ownerid' => 10, 'creationdata' => 1000, 'name' => 'Attackers'],
            ['id' => 2, 'ownerid' => 20, 'creationdata' => 2000, 'name' => 'Defenders'],
        ]);
        $this->source->table('guild_ranks')->insert([
            ['id' => 1, 'guild_id' => 1, 'level' => 3, 'name' => 'Leader'],
            ['id' => 2, 'guild_id' => 2, 'level' => 3, 'name' => 'Leader'],
        ]);
        $this->source->table('guild_membership')->insert([
            ['player_id' => 10, 'guild_id' => 1, 'rank_id' => 1],
            ['player_id' => 20, 'guild_id' => 2, 'rank_id' => 2],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('war_source');
        if ($this->admin !== null && $this->schemaName !== null) {
            $this->admin->statement('DROP DATABASE `'.$this->schemaName.'`');
        }
        DB::purge('war_admin');
        parent::tearDown();
    }

    public function test_start_is_idempotent_and_requires_runtime_evidence_before_acknowledgement(): void
    {
        $id = $this->start();
        $this->source->statement('CALL laac_bridge_war_ack_v1(?)', [$id]);
        $this->assertSame('queued', $this->source->table('laac_bridge_commands')->value('state'));
        $this->execute($id);
        $this->assertSame(1, $this->source->table('guild_wars')->count());
        $this->refreshAndAcknowledge($id);
        $this->assertSame('war_started', $this->source->table('laac_bridge_commands')->value('result_code'));
        $this->assertSame(4, $this->source->table('laac_bridge_war_notices')->count());
    }

    public function test_all_installers_replace_routines_without_losing_data_or_routine_grants(): void
    {
        $this->installCompleteBridge();
        $this->start();
        $this->death((string) Str::uuid());
        $before = $this->source->select('SELECT ROUTINE_NAME,ROUTINE_DEFINITION FROM information_schema.ROUTINES
            WHERE ROUTINE_SCHEMA=DATABASE() ORDER BY ROUTINE_NAME');
        $this->assertCount(19, $before);
        $names = array_column($before, 'ROUTINE_NAME');
        $this->assertContains('laac_character_login_restriction_v1', $names);
        $this->assertContains('laac_bridge_war_death_v2', $names);
        $counts = [];
        foreach ($this->source->select('SHOW TABLES') as $table) {
            $name = (string) array_values((array) $table)[0];
            $counts[$name] = $this->source->table($name)->count();
        }
        $ledger = $this->source->table('laac_bridge_wars')->first();
        $commands = $this->source->table('laac_bridge_commands')->get()->toArray();
        // Root normally uses global privileges, so explicitly seed a grant confined to this disposable schema.
        $grantee = $this->source->selectOne('SELECT CURRENT_USER() AS grantee')->grantee;
        [$username, $host] = explode('@', $grantee, 2);
        $pdo = $this->source->getPdo();
        $this->source->statement('GRANT EXECUTE ON PROCEDURE `'.$this->schemaName.'`.`laac_bridge_ping_v1` TO '
            .$pdo->quote($username).'@'.$pdo->quote($host));
        $grants = $this->routineGrants();
        $this->assertNotEmpty($grants, 'The reinstall test must compare actual routine-specific grants.');
        foreach ($before as $routine) {
            $this->source->unprepared('CREATE OR REPLACE PROCEDURE `'.$routine->ROUTINE_NAME.'`()
                SQL SECURITY INVOKER BEGIN DO 1; END');
        }
        $this->installCompleteBridge();
        $this->assertEquals($before, $this->source->select(
            'SELECT ROUTINE_NAME,ROUTINE_DEFINITION FROM information_schema.ROUTINES
                WHERE ROUTINE_SCHEMA=DATABASE() ORDER BY ROUTINE_NAME',
        ));
        $this->assertEquals($grants, $this->routineGrants());
        foreach ($counts as $name => $count) {
            $this->assertSame($count, $this->source->table($name)->count(), $name.' lost rows during reinstall.');
        }
        $this->assertEquals($ledger, $this->source->table('laac_bridge_wars')->first());
        $this->assertEquals($commands, $this->source->table('laac_bridge_commands')->get()->toArray());
        $this->assertSame(1, $this->source->table('guildwar_kills')->count());
        $this->source->statement('CALL laac_bridge_war_due_v1(?,?,?)', [1, 'primary', 'test']);
    }

    public function test_death_limit_is_exact_and_late_peace_cannot_overwrite_the_original_result(): void
    {
        $this->start(2);
        $event = (string) Str::uuid();
        $this->death($event);
        $this->death($event);
        $this->assertSame(1, $this->source->table('guildwar_kills')->count());
        $this->death((string) Str::uuid());
        $before = $this->source->table('laac_bridge_wars')->value('terminal_receipt');
        $this->assertSame('one', json_decode($before, true)['outcome']);
        $this->death((string) Str::uuid());
        $this->assertSame(2, $this->source->table('guildwar_kills')->count());
        $rules = json_decode($this->source->table('laac_bridge_wars')->value('terms'), true);
        $late = $this->command('guild.war.end.v1', ['terms' => $rules, 'requested_result' => [
            'outcome' => 'draw', 'reason' => 'peace', 'actor' => ['guild' => '2', 'character' => '20'],
        ]]);
        $this->execute($late);
        $this->refreshAndAcknowledge($late);
        $this->assertSame($before, $this->source->table('laac_bridge_wars')->value('terminal_receipt'));
        $result = $this->source->table('laac_bridge_commands')->where('id', $late)->first();
        $this->assertSame('war_already_ended', $result->result_code);
        $this->assertSame('one', json_decode($result->result_json, true)['outcome']);
    }

    public function test_peace_draw_and_admin_unresolved_are_explicit_not_computed_from_frags(): void
    {
        $this->start();
        $this->death((string) Str::uuid());
        $end = $this->command('guild.war.end.v1', ['requested_result' => [
            'outcome' => 'draw', 'reason' => 'peace', 'actor' => ['guild' => '2', 'character' => '20'],
        ]]);
        $this->execute($end);
        $this->refreshAndAcknowledge($end);
        $receipt = json_decode($this->source->table('laac_bridge_wars')->value('terminal_receipt'), true);
        $this->assertSame('draw', $receipt['outcome']);
        $this->assertSame(1, $receipt['one_kills']);
        $this->assertGreaterThan(0, $this->source->table('guild_wars')->value('ended'));
    }

    public function test_deadline_ends_without_portal_scheduler_and_excludes_the_late_kill(): void
    {
        $this->start();
        $this->source->table('laac_bridge_wars')->update(['due_at' => time() - 1]);
        $this->death((string) Str::uuid());
        $this->assertSame(0, $this->source->table('guildwar_kills')->count());
        $receipt = json_decode($this->source->table('laac_bridge_wars')->value('terminal_receipt'), true);
        $this->assertSame('time_limit', $receipt['reason']);
        $this->assertSame('draw', $receipt['outcome']);
    }

    public function test_admin_unresolved_and_late_surrender_preserve_the_first_terminal_receipt(): void
    {
        $this->start();
        $end = $this->command('guild.war.end.v1', ['requested_result' => [
            'outcome' => 'unresolved', 'reason' => 'administrative', 'admin_id' => 1,
        ]]);
        $this->execute($end);
        $this->refreshAndAcknowledge($end);
        $proof = $this->source->table('laac_bridge_wars')->value('terminal_receipt');
        $this->assertSame('unresolved', json_decode($proof, true)['outcome']);
        $late = $this->command('guild.war.end.v1', ['requested_result' => [
            'outcome' => 'two', 'reason' => 'surrender', 'actor' => ['guild' => '1', 'character' => '10'],
        ]]);
        $this->source->table('laac_bridge_commands')->where('id', $late)->update(['expires_at' => 1]);
        $this->execute($late);
        $this->refreshAndAcknowledge($late);
        $this->assertSame($proof, $this->source->table('laac_bridge_wars')->value('terminal_receipt'));
        $this->assertSame('war_already_ended',
            $this->source->table('laac_bridge_commands')->where('id', $late)->value('result_code'));
    }

    public function test_a_start_acknowledged_after_the_last_frag_returns_the_terminal_result(): void
    {
        $start = $this->start(2);
        $this->death((string) Str::uuid());
        $this->death((string) Str::uuid());
        $this->refreshAndAcknowledge($start);
        $this->assertSame('war_already_ended',
            $this->source->table('laac_bridge_commands')->where('id', $start)->value('result_code'));
        $this->assertSame(4, $this->source->table('guild_wars')->value('status'));
    }

    public function test_surrender_delay_and_payload_integrity_are_enforced_in_source_sql(): void
    {
        $this->start();
        $end = $this->command('guild.war.end.v1', ['requested_result' => [
            'outcome' => 'two', 'reason' => 'surrender', 'actor' => ['guild' => '1', 'character' => '10'],
        ]]);
        $this->execute($end);
        $this->assertSame('surrender_forbidden',
            $this->source->table('laac_bridge_commands')->where('id', $end)->value('result_code'));
        $this->assertNull($this->source->table('laac_bridge_wars')->value('terminal_receipt'));
        $tampered = $this->command('guild.war.end.v1');
        $this->source->table('laac_bridge_commands')->where('id', $tampered)
            ->update(['payload_hash' => str_repeat('0', 64)]);
        $this->execute($tampered);
        $this->assertSame('queued',
            $this->source->table('laac_bridge_commands')->where('id', $tampered)->value('state'));
    }

    public function test_actual_runtime_dissolution_ends_its_war_in_the_same_transaction(): void
    {
        $this->start();
        $payload = json_encode(['mode' => 'user', 'action' => 'dissolve', 'guild_id' => '1',
            'guild_created' => '1000', 'guild_owner' => '10', 'owner_account' => '1',
            'target_id' => '0', 'target_account' => '0', 'target_rank' => '0',
            'ban' => null, 'candidates' => []], JSON_THROW_ON_ERROR);
        $id = (string) Str::ulid();
        $this->source->table('laac_bridge_commands')->insert(['id' => $id, 'protocol_version' => 1,
            'server_key' => 'primary', 'profile' => 'test', 'operation' => 'guild.dissolve.v2',
            'payload' => $payload, 'payload_hash' => hash('sha256', $payload),
            'created_at' => time(), 'expires_at' => time() + 120]);
        $this->source->table('players_online')->insert(['player_id' => 10]);
        $this->source->statement('CALL laac_bridge_guild_lifecycle_v2(?,?,?,?,?,?)', [$id, 'primary', 'test', 1, 1, 1]);
        $this->assertNull($this->source->table('guilds')->where('id', 1)->first());
        $receipt = json_decode($this->source->table('laac_bridge_wars')->value('terminal_receipt'), true);
        $this->assertSame('guild_deleted', $receipt['reason']);
        $this->assertSame('two', $receipt['outcome']);
        $this->assertSame('dissolution:'.$id, $receipt['terminal_id']);
        $this->assertSame(4, $this->source->table('guild_wars')->value('status'));
        $this->assertSame(2, $this->source->table('players')->count());
    }

    public function test_a_failed_frag_transaction_leaves_no_counter_or_deduplication_marker(): void
    {
        $this->start();
        $this->source->unprepared("CREATE TRIGGER fail_frag AFTER INSERT ON guildwar_kills FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Injected test failure'");
        $event = (string) Str::uuid();
        try {
            $this->death($event);
            $this->fail('The source failure was swallowed.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Injected test failure', $exception->getMessage());
        }
        $this->assertSame(0, $this->source->table('guildwar_kills')->count());
        $this->assertSame(0, $this->source->table('laac_bridge_war_deaths')->count());
        $this->assertSame(0, $this->source->table('laac_bridge_wars')->value('one_kills'));
        $this->source->unprepared('DROP TRIGGER fail_frag');
        $this->death($event);
        $this->assertSame(1, $this->source->table('guildwar_kills')->count());
    }

    public function test_an_expired_undelivered_start_rejects_without_creating_a_war(): void
    {
        $id = $this->command('guild.war.start.v1');
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['expires_at' => time() - 1]);
        $this->execute($id);
        $this->assertSame('expired', $this->source->table('laac_bridge_commands')->where('id', $id)
            ->value('result_code'));
        $this->assertSame(0, $this->source->table('guild_wars')->count());
        $this->assertSame(0, $this->source->table('laac_bridge_wars')->count());
    }

    public function test_a_committed_start_survives_ttl_and_replays_without_a_second_war(): void
    {
        $id = $this->start();
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['expires_at' => time() - 1]);
        $this->execute($id);
        $this->refreshAndAcknowledge($id);
        $this->assertSame('war_started', $this->source->table('laac_bridge_commands')->where('id', $id)
            ->value('result_code'));
        $this->assertSame(1, $this->source->table('guild_wars')->count());
    }

    public function test_a_retried_death_cannot_move_to_a_later_war_between_the_same_guilds(): void
    {
        $this->start();
        $event = (string) Str::uuid();
        $context = $this->deathContext();
        $this->source->unprepared("CREATE TRIGGER reject_first_death BEFORE INSERT ON guildwar_kills FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Injected frozen-death failure'");
        try {
            $this->frozenDeath($event, $context);
            $this->fail('The first death attempt should have failed.');
        } catch (QueryException) {
            $this->assertSame(0, $this->source->table('laac_bridge_war_deaths')->count());
        }
        $this->source->unprepared('DROP TRIGGER reject_first_death');
        $end = $this->command('guild.war.end.v1', ['requested_result' => [
            'outcome' => 'unresolved', 'reason' => 'administrative', 'admin_id' => 1,
        ]]);
        $this->execute($end);
        $terminal = $this->source->table('laac_bridge_wars')->where('war_id', 1)->value('terminal_receipt');
        $next = $this->command('guild.war.start.v1', ['agreement_id' => '2',
            'external_war_id' => null, 'started_at' => null]);
        $this->execute($next);
        $this->frozenDeath($event, $context);
        $this->assertSame(0, $this->source->table('guildwar_kills')->count());
        $this->assertSame(0, $this->source->table('laac_bridge_wars')->where('war_id', 2)->value('one_kills'));
        $this->assertSame($terminal, $this->source->table('laac_bridge_wars')->where('war_id', 1)
            ->value('terminal_receipt'));
    }

    public function test_death_retry_preserves_membership_names_and_original_time(): void
    {
        $this->start();
        $context = $this->deathContext();
        $this->source->table('guild_membership')->where('player_id', 10)->update(['guild_id' => 999]);
        $this->source->table('players')->where('id', 10)->update(['name' => 'Renamed']);
        $this->frozenDeath((string) Str::uuid(), $context);
        $kill = $this->source->table('guildwar_kills')->sole();
        $this->assertSame(1, $kill->killerguild);
        $this->assertSame('Aggressor', $kill->killer);
        $this->assertSame($context['occurred_at'], $kill->time);
        $this->assertSame(1, $this->source->table('laac_bridge_wars')->value('one_kills'));
        $event = (string) Str::uuid();
        $this->frozenDeath($event, $context);
        $this->frozenDeath($event, $context);
        $this->assertSame(2, $this->source->table('guildwar_kills')->count());
        $this->expectException(QueryException::class);
        $this->frozenDeath($event, [...$context, 'killer_guild' => 999]);
    }

    public function test_delayed_pre_deadline_death_counts_before_an_uncommitted_deadline_result(): void
    {
        $this->start();
        $started = time() - 10;
        $this->source->table('guild_wars')->update(['started' => $started]);
        $this->source->table('laac_bridge_wars')->update(['started_at' => $started, 'due_at' => time() - 1]);
        $context = $this->deathContext();
        $context['occurred_at'] = time() - 3;
        $this->frozenDeath((string) Str::uuid(), $context);
        $receipt = json_decode($this->source->table('laac_bridge_wars')->value('terminal_receipt'), true);
        $this->assertSame(1, $receipt['one_kills']);
        $this->assertSame('time_limit', $receipt['reason']);
        $this->assertSame('one', $receipt['outcome']);
    }

    public function test_a_frozen_death_cannot_use_a_reused_war_identity(): void
    {
        $this->start();
        $context = $this->deathContext();
        $this->expectException(QueryException::class);
        $this->frozenDeath((string) Str::uuid(), [...$context, 'started_at' => $context['started_at'] - 1]);
    }

    public function test_a_frozen_death_cannot_write_into_a_foreign_scope(): void
    {
        $this->start();
        $this->source->table('laac_bridge_wars')->update(['server_key' => 'foreign']);
        $this->expectException(QueryException::class);
        $this->frozenDeath((string) Str::uuid(), $this->deathContext());
    }

    public function test_the_context_free_death_entry_point_fails_closed(): void
    {
        $this->start();
        $this->expectException(QueryException::class);
        $this->source->statement('CALL laac_bridge_war_death_v1(?,?,?,?,?)',
            [(string) Str::uuid(), 20, 10, 'primary', 'test']);
    }

    /**
     * Capture immutable context before any simulated outage or membership change.
     *
     * @return array<string, mixed>
     *
     * @throws QueryException If the isolated source fixture cannot be read.
     */
    private function deathContext(): array
    {
        $war = $this->source->table('guild_wars')->orderByDesc('id')->first();

        return ['war_id' => $war->id, 'started_at' => $war->started, 'occurred_at' => time(),
            'victim_id' => 20, 'killer_id' => 10, 'victim_guild' => 2, 'killer_guild' => 1,
            'victim_name' => 'Defender', 'killer_name' => 'Aggressor'];
    }

    /**
     * @param  array<string, mixed>  $context  Frozen engine-side evidence, not current character membership.
     *
     * @throws QueryException If the source rejects the context or its transaction fails.
     */
    private function frozenDeath(string $event, array $context): void
    {
        $this->source->statement('CALL laac_bridge_war_death_v2(?,?,?,?,?,?,?,?,?,?,?,?)', [
            $event, $context['war_id'], $context['started_at'], $context['occurred_at'],
            $context['victim_id'], $context['killer_id'], $context['victim_guild'], $context['killer_guild'],
            $context['victim_name'], $context['killer_name'], 'primary', 'test',
        ]);
    }

    /** @return array<int, object> Routine-specific grants, without mutable grant timestamps. */
    private function routineGrants(): array
    {
        return $this->source->select('SELECT Host,User,Routine_name,Routine_type,Proc_priv FROM mysql.procs_priv
            WHERE Db=? ORDER BY Host,User,Routine_name,Routine_type', [$this->schemaName]);
    }

    /** @throws QueryException If any shipped installer cannot be replayed in the disposable schema. */
    private function installCompleteBridge(): void
    {
        $files = [...(glob(base_path('integrations/tfs/shared/sql/*.sql')) ?: []),
            ...(glob(base_path('integrations/tfs/shared/tfs-1.x/sql/*.sql')) ?: [])];
        usort($files, fn (string $left, string $right): int => strcmp(basename($left), basename($right)));
        $this->assertCount(10, $files);
        foreach ($files as $file) {
            $this->installSql($file);
        }
    }

    /** @throws QueryException If the war installer is incompatible with the disposable schema. */
    private function installWars(): void
    {
        $this->installSql(base_path('integrations/tfs/shared/tfs-1.x/sql/010_guild_wars.sql'));
    }

    /** @throws QueryException If a table/index/routine in the selected installer cannot be installed. */
    private function installSql(string $file): void
    {
        $sql = (string) file_get_contents($file);
        [$tables, $routines] = array_pad(explode('DELIMITER $$', $sql, 2), 2, '');
        $this->source->unprepared($tables);
        foreach (explode('$$', str_replace(['DELIMITER ;', 'DELIMITER $$'], '', $routines)) as $routine) {
            if (trim($routine) !== '') {
                $this->source->unprepared($routine);
            }
        }
    }

    private function start(int $fragLimit = 100): string
    {
        config()->set('game-guild-wars.frag_limits', '2,25,50,100,200');
        $id = $this->command('guild.war.start.v1', [
            'terms' => app(GuildWarConfiguration::class)->terms(7, $fragLimit),
        ]);
        $this->execute($id);

        $this->assertSame('queued', $this->source->table('laac_bridge_commands')->where('id', $id)->value('state'),
            (string) $this->source->table('laac_bridge_commands')->where('id', $id)->value('result_code'));

        return $id;
    }

    /** @param array<string, mixed> $overrides */
    private function command(string $operation, array $overrides = []): string
    {
        $ledger = $this->source->table('laac_bridge_wars')->first();
        $payload = json_encode(['agreement_id' => '1', 'identities' => [
            'one' => ['id' => '1', 'created' => '1000', 'owner' => '10', 'name' => 'Attackers'],
            'two' => ['id' => '2', 'created' => '2000', 'owner' => '20', 'name' => 'Defenders'],
        ], 'terms' => $ledger === null ? app(GuildWarConfiguration::class)->terms(7, 100)
            : json_decode($ledger->terms, true, 32, JSON_THROW_ON_ERROR), 'mode' => 'consensual',
            'started_at' => $ledger === null ? null : (int) $ledger->started_at,
            'not_before' => time() - 1, 'external_war_id' => $ledger === null ? null : (string) $ledger->war_id,
            'requested_result' => null, ...$overrides], JSON_THROW_ON_ERROR);
        $id = (string) Str::ulid();
        $this->source->table('laac_bridge_commands')->insert(['id' => $id, 'protocol_version' => 1,
            'server_key' => 'primary', 'profile' => 'test', 'operation' => $operation,
            'payload' => $payload, 'payload_hash' => hash('sha256', $payload),
            'created_at' => time(), 'expires_at' => time() + 120]);

        return $id;
    }

    private function execute(string $id): void
    {
        $this->source->statement('CALL laac_bridge_war_command_v1(?,?,?,?)', [$id, 'primary', 'test', true]);
    }

    private function refreshAndAcknowledge(string $id): void
    {
        $this->source->statement('UPDATE laac_bridge_wars SET refreshed_version=runtime_version');
        $this->source->statement('CALL laac_bridge_war_ack_v1(?)', [$id]);
    }

    private function death(string $event): void
    {
        $this->deathContexts[$event] ??= $this->deathContext();
        $this->frozenDeath($event, $this->deathContexts[$event]);
    }
}
