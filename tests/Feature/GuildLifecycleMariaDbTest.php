<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\Data\GameBridgeCommandData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laac\TfsGameDriver\Bridge\DatabaseBridgeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GameDriver\InstallsGuildRuntimeSql;
use Tests\TestCase;

/** Real procedure checks in disposable schemas only; never configure either operator database here. */
class GuildLifecycleMariaDbTest extends TestCase
{
    use InstallsGuildRuntimeSql;

    private Connection $source;

    private ?Connection $admin = null;

    private ?string $schemaName = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('LAAC_TEST_MARIADB_BRIDGE') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_BRIDGE=1 for disposable lifecycle SQL tests.');
        }
        $this->schemaName = 'laac_lifecycle_test_'.bin2hex(random_bytes(6));
        $settings = ['driver' => 'mysql', 'host' => getenv('LAAC_BRIDGE_TEST_HOST') ?: 'app-db', 'port' => 3306,
            'username' => getenv('LAAC_BRIDGE_TEST_USER') ?: 'root',
            'password' => getenv('LAAC_BRIDGE_TEST_PASSWORD') ?: 'root', 'database' => 'mysql',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
        config()->set('database.connections.lifecycle_admin', $settings);
        $this->admin = DB::connection('lifecycle_admin');
        $this->admin->statement('CREATE DATABASE `'.$this->schemaName.'`');
        config()->set('database.connections.lifecycle_source', [...$settings, 'database' => $this->schemaName]);
        $this->source = DB::connection('lifecycle_source');
        foreach ([
            'accounts (id INT PRIMARY KEY, premium_ends_at BIGINT NOT NULL DEFAULT 0)',
            'players (id INT PRIMARY KEY, account_id INT, name VARCHAR(255), level INT DEFAULT 25,
                group_id INT DEFAULT 1, deletion INT DEFAULT 0, deleted INT DEFAULT 0)',
            'guilds (id INT PRIMARY KEY, ownerid INT, creationdata BIGINT)',
            'guild_ranks (id INT PRIMARY KEY, guild_id INT, level INT)',
            'guild_membership (player_id INT PRIMARY KEY, guild_id INT, rank_id INT, nick VARCHAR(255))',
            'guild_invites (player_id INT, guild_id INT)',
            'players_online (player_id INT PRIMARY KEY)',
            'account_bans (account_id INT PRIMARY KEY, expires_at BIGINT, banned_at BIGINT DEFAULT 0,
                banned_by INT DEFAULT 0, reason VARCHAR(255) DEFAULT "")',
            'guild_wars (id INT PRIMARY KEY, guild1 INT, guild2 INT, status INT, ended BIGINT)',
        ] as $definition) {
            $this->source->unprepared('CREATE TABLE '.$definition.' ENGINE=InnoDB');
        }
        $this->source->unprepared((string) file_get_contents(base_path('integrations/tfs/sql/001_bridge.sql')));
        $procedure = (string) file_get_contents(base_path(
            'integrations/tfs/nekiro-1.5-8.6/sql/005_guild_lifecycle.sql',
        ));
        $procedure = preg_replace('/^DELIMITER.*$/m', '', $procedure);
        $this->source->unprepared(str_replace('END$$', 'END', (string) $procedure));
        $this->source->table('accounts')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);
        $this->source->table('players')->insert([['id' => 10, 'account_id' => 1], ['id' => 20, 'account_id' => 2]]);
        $this->source->table('guilds')->insert(['id' => 1, 'ownerid' => 10, 'creationdata' => 1000]);
        $this->source->table('guild_ranks')->insert([['id' => 1, 'guild_id' => 1, 'level' => 1],
            ['id' => 2, 'guild_id' => 1, 'level' => 2], ['id' => 3, 'guild_id' => 1, 'level' => 3]]);
        $this->source->table('guild_membership')->insert([
            ['player_id' => 10, 'guild_id' => 1, 'rank_id' => 3, 'nick' => ''],
            ['player_id' => 20, 'guild_id' => 1, 'rank_id' => 2, 'nick' => '']]);
    }

    protected function tearDown(): void
    {
        DB::purge('lifecycle_source');
        if ($this->admin !== null && $this->schemaName !== null) {
            $this->admin->statement('DROP DATABASE `'.$this->schemaName.'`');
        }
        DB::purge('lifecycle_admin');
        parent::tearDown();
    }

    public function test_runtime_creation_commits_once_and_preserves_trigger_ranks_for_online_founder(): void
    {
        $this->installGuildRuntimeSql($this->source);
        $this->source->statement('ALTER TABLE guilds MODIFY id INT AUTO_INCREMENT, ADD COLUMN motd VARCHAR(255),
            ADD UNIQUE KEY (name), ADD UNIQUE KEY (ownerid)');
        $this->source->statement('ALTER TABLE guild_ranks MODIFY id INT AUTO_INCREMENT');
        $this->source->unprepared("CREATE TRIGGER guild_default_ranks AFTER INSERT ON guilds FOR EACH ROW
            INSERT INTO guild_ranks (guild_id,level,name)
            VALUES (NEW.id,1,'a Member'),(NEW.id,2,'a Vice-Leader'),(NEW.id,3,'the Leader')");
        $this->source->table('players')->insert(['id' => 30, 'account_id' => 3, 'name' => 'Founder']);
        $this->source->table('players_online')->insert(['player_id' => 30]);

        $transport = new DatabaseBridgeTransport($this->source);
        $id = (string) Str::ulid();
        $birth = time();
        $payload = json_encode(['name' => "Founder's Guild", 'character_id' => '30', 'account_id' => '3',
            'created_at' => $birth, 'minimum_level' => 20, 'minimum_age_days' => 0, 'premium_required' => false,
            'maximum_led' => 1], JSON_THROW_ON_ERROR);
        $transport->send(new GameBridgeCommandData($id, 'primary', 'test', 'guild.create.v1',
            $payload, hash('sha256', $payload), $birth, $birth + 120));
        $parameters = [$id, 'primary', 'test', 30, 1];
        $this->source->statement('CALL laac_bridge_guild_create_v1(?,?,?,?,?)', $parameters);
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['expires_at' => $birth - 1]);
        $this->source->statement('CALL laac_bridge_guild_create_v1(?,?,?,?,?)', $parameters);

        $result = $transport->result($id);
        $this->assertSame('queued', $result['state']);
        $this->assertSame('runtime_pending', $result['code']);
        $guild = $this->source->table('guilds')->where('ownerid', 30)->sole();
        $this->assertSame("Founder's Guild", $guild->name);
        $this->assertSame(3, $this->source->table('guild_ranks')->where('guild_id', $guild->id)->count());
        $membership = $this->source->table('guild_membership')->where('player_id', 30)->sole();
        $this->assertSame('the Leader', $this->source->table('guild_ranks')->where('id', $membership->rank_id)
            ->value('name'));
        $notice = $this->source->table('laac_bridge_guild_notifications')->where('command_id', $id)->sole();
        $this->assertSame('create_self', $notice->event_key);
        $this->assertSame(30, (int) $notice->character_id);
        $proof = $this->source->table('laac_bridge_guild_executions')->where('command_id', $id)->sole();
        $this->assertSame(['guild_id' => (string) $guild->id, 'guild_created' => $birth, 'character_id' => '30'],
            json_decode($proof->source_result, true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_transfer_commits_both_ranks_and_owner_once(): void
    {
        $id = $this->command();
        $this->execute($id);
        $this->assertSame('applied', $this->source->table('laac_bridge_commands')->value('state'));
        $this->assertSame(20, (int) $this->source->table('guilds')->value('ownerid'));
        $this->assertSame(2, (int) $this->source->table('guild_membership')->where('player_id', 10)->value('rank_id'));
        $this->assertSame(3, (int) $this->source->table('guild_membership')->where('player_id', 20)->value('rank_id'));
        $this->execute($id);
        $this->assertSame(20, (int) $this->source->table('guilds')->value('ownerid'));
    }

    #[DataProvider('rejections')]
    public function test_guards_reject_without_partial_source_changes(string $condition, string $expected): void
    {
        $id = $this->command();
        match ($condition) {
            'online' => $this->source->table('players_online')->insert(['player_id' => 10]),
            'banned' => $this->source->table('account_bans')->insert(['account_id' => 2, 'expires_at' => 0]),
            'owner' => $this->source->table('guilds')->update(['ownerid' => 99]),
            'rank' => $this->source->table('guild_membership')->where('player_id', 20)->update(['rank_id' => 1]),
            'deleting' => $this->source->table('players')->where('id', 20)->update(['deletion' => 123]),
            'rollback' => $this->source->unprepared("CREATE TRIGGER deny_owner BEFORE UPDATE ON guilds FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Injected owner write failure'"),
            default => null,
        };
        try {
            $this->execute($id, $condition !== 'memory_online');
            $this->assertNotSame('rollback', $condition);
            $this->assertSame($expected, $this->source->table('laac_bridge_commands')->value('result_code'));
        } catch (QueryException $exception) {
            $this->assertSame('rollback', $condition, $exception->getMessage());
            $this->assertSame('queued', $this->source->table('laac_bridge_commands')->value('state'));
        }
        $this->assertSame(3, (int) $this->source->table('guild_membership')->where('player_id', 10)->value('rank_id'));
        $this->assertSame($condition === 'owner' ? 99 : 10, (int) $this->source->table('guilds')->value('ownerid'));
    }

    /** @return list<array{string, string}> */
    public static function rejections(): array
    {
        return [['online', 'character_online'], ['memory_online', 'character_online'],
            ['banned', 'character_ineligible'], ['owner', 'guild_changed'], ['rank', 'character_ineligible'],
            ['deleting', 'character_ineligible'], ['rollback', '']];
    }

    public function test_admin_transfer_requires_engine_opt_in_and_accepts_an_eligible_member(): void
    {
        $id = $this->command(['mode' => 'admin', 'target_rank' => '1']);
        $this->source->table('guild_membership')->where('player_id', 20)->update(['rank_id' => 1]);
        $this->execute($id, adminAllowed: false);
        $this->assertSame('rejected', $this->source->table('laac_bridge_commands')->value('state'));
        $second = $this->command(['mode' => 'admin', 'target_rank' => '1']);
        $this->execute($second);
        $this->assertSame('applied', $this->source->table('laac_bridge_commands')->where('id', $second)
            ->value('state'));
        $this->assertSame(20, (int) $this->source->table('guilds')->value('ownerid'));
    }

    public function test_dissolution_preserves_history_and_other_guilds_and_blocks_active_war(): void
    {
        $this->source->table('guilds')->insert(['id' => 2, 'ownerid' => 99, 'creationdata' => 2000]);
        $this->source->table('guild_wars')->insert(['id' => 1, 'guild1' => 1, 'guild2' => 2,
            'status' => 1, 'ended' => 0]);
        $payload = ['action' => 'dissolve', 'target_id' => '0', 'target_account' => '0', 'target_rank' => '0'];
        $id = $this->command($payload);
        $this->execute($id);
        $this->assertSame('active_war', $this->source->table('laac_bridge_commands')->value('result_code'));
        $this->source->table('guild_wars')->update(['ended' => time()]);
        $this->source->table('players_online')->insert(['player_id' => 20]);
        $online = $this->command($payload);
        $this->execute($online);
        $this->assertSame('guild_online', $this->source->table('laac_bridge_commands')->where('id', $online)
            ->value('result_code'));
        $this->source->table('players_online')->delete();
        $success = $this->command($payload);
        $this->execute($success);
        $this->assertSame('applied', $this->source->table('laac_bridge_commands')->where('id', $success)
            ->value('state'));
        $this->assertSame(2, (int) $this->source->table('guilds')->sole()->id);
        $this->assertSame(1, $this->source->table('guild_wars')->count());
        $this->assertSame(0, $this->source->table('guild_membership')->count());
    }

    public function test_succession_requires_exact_ban_and_rechecks_current_ranking(): void
    {
        $this->source->table('account_bans')->insert(['account_id' => 1, 'expires_at' => 0,
            'banned_at' => 100, 'banned_by' => 99, 'reason' => 'Permanent']);
        $payload = ['mode' => 'system',
            'ban' => ['started' => '100', 'moderator' => '99', 'reason_hash' => hash('sha256', 'Permanent')],
            'candidates' => [['id' => '20', 'joined_at' => null]]];
        $this->source->table('players')->insert(['id' => 30, 'account_id' => 3, 'level' => 100]);
        $this->source->table('guild_membership')->insert(['player_id' => 30, 'guild_id' => 1,
            'rank_id' => 2, 'nick' => '']);
        $id = $this->command($payload);
        $this->execute($id);
        $this->assertSame('candidate_changed', $this->source->table('laac_bridge_commands')->value('result_code'));
        $this->source->table('guild_membership')->where('player_id', 30)->delete();
        $success = $this->command($payload);
        $this->execute($success);
        $this->assertSame('applied', $this->source->table('laac_bridge_commands')->where('id', $success)
            ->value('state'));
        $this->assertSame(20, (int) $this->source->table('guilds')->value('ownerid'));
    }

    public function test_dissolution_refuses_confirmed_guild_house_ownership_in_both_protocols(): void
    {
        $this->source->unprepared('CREATE TABLE houses (id INT UNSIGNED PRIMARY KEY, owner INT UNSIGNED,
            paid BIGINT UNSIGNED DEFAULT 100, warnings INT UNSIGNED DEFAULT 3) ENGINE=InnoDB');
        $this->source->unprepared((string) file_get_contents(base_path(
            'integrations/tfs/patches/house-auctions/001_house_auctions.sql',
        )));
        $this->source->table('houses')->insert(['id' => 1, 'owner' => 10]);
        $this->source->table('engine_house_owners')->insert(['house_id' => 1, 'player_id' => 10,
            'guild_id' => 1, 'house_kind' => 'guild_house', 'primary_price' => 100, 'acquisition_price' => 100,
            'operation_id' => 'purchase', 'acquired_at' => 1200]);

        $payload = ['action' => 'dissolve', 'target_id' => '0', 'target_account' => '0', 'target_rank' => '0'];
        $legacy = $this->command($payload);
        $this->execute($legacy);
        $this->assertSame('guild_house_owned', $this->source->table('laac_bridge_commands')->where('id', $legacy)
            ->value('result_code'));

        $this->installGuildRuntimeSql($this->source);
        $runtime = $this->command([...$payload, 'mode' => 'admin']);
        $this->source->table('laac_bridge_commands')->where('id', $runtime)
            ->update(['operation' => 'guild.lifecycle.admin.v2']);
        $this->source->statement('CALL laac_bridge_guild_lifecycle_v2(?,?,?,?,?,?)',
            [$runtime, 'primary', 'test', 1, 1, 1]);
        $this->assertSame('guild_house_owned', $this->source->table('laac_bridge_commands')->where('id', $runtime)
            ->value('result_code'));
        $this->assertSame(1, $this->source->table('guilds')->count());
        $this->assertSame(2, $this->source->table('guild_membership')->count());
        $this->assertSame(10, (int) $this->source->table('houses')->value('owner'));
    }

    public function test_guild_house_representative_change_commits_with_leadership_and_preserves_acquisition(): void
    {
        $this->source->unprepared('CREATE TABLE houses (id INT UNSIGNED PRIMARY KEY, owner INT UNSIGNED,
            paid BIGINT UNSIGNED DEFAULT 100, warnings INT UNSIGNED DEFAULT 3) ENGINE=InnoDB');
        $this->source->unprepared((string) file_get_contents(base_path(
            'integrations/tfs/patches/house-auctions/001_house_auctions.sql',
        )));
        $ownership = (string) file_get_contents(base_path(
            'integrations/tfs/patches/house-auctions/002_house_ownership.sql',
        ));
        [$storage, $triggers] = explode('DELIMITER $$', $ownership);
        $this->source->unprepared($storage);
        foreach (array_filter(array_map(trim(...), explode('$$', str_replace('DELIMITER ;', '', $triggers)))) as $sql) {
            $this->source->unprepared($sql);
        }
        $this->installGuildRuntimeSql($this->source);
        $this->source->table('houses')->insert(['id' => 1, 'owner' => 10]);
        $this->source->table('engine_house_owners')->insert(['house_id' => 1, 'player_id' => 10,
            'guild_id' => 1, 'house_kind' => 'guild_house', 'primary_price' => 100, 'acquisition_price' => 150,
            'operation_id' => 'purchase', 'acquired_at' => 1200]);
        $id = $this->command();
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['operation' => 'guild.leadership.v2']);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->source->statement('CALL laac_bridge_guild_lifecycle_v2(?,?,?,?,?,?)',
                [$id, 'primary', 'test', 1, 2, 1]);
        }

        $house = $this->source->table('houses')->sole();
        $evidence = $this->source->table('engine_house_owners')->sole();
        $transfer = $this->source->table('engine_house_representative_transfers')->sole();
        $this->assertSame(20, (int) $this->source->table('guilds')->value('ownerid'));
        $this->assertSame(20, (int) $house->owner);
        $this->assertSame(100, (int) $house->paid);
        $this->assertSame(3, (int) $house->warnings);
        $this->assertSame(20, (int) $evidence->player_id);
        $this->assertSame(150, (int) $evidence->acquisition_price);
        $this->assertSame('purchase', $evidence->operation_id);
        $this->assertSame($id, $transfer->command_id);
        $this->assertSame((int) $evidence->ownership_revision, (int) $transfer->ownership_revision);
        $this->assertSame('queued', $this->source->table('laac_bridge_commands')->where('id', $id)->value('state'));

        $this->source->table('houses')->where('id', 1)->update(['owner' => 99]);
        $this->source->table('houses')->where('id', 1)->update(['owner' => 20]);
        $stale = $this->command(['guild_owner' => '20', 'owner_account' => '2', 'target_id' => '10',
            'target_account' => '1']);
        $this->source->table('laac_bridge_commands')->where('id', $stale)
            ->update(['operation' => 'guild.leadership.v2']);
        $this->source->statement('CALL laac_bridge_guild_lifecycle_v2(?,?,?,?,?,?)',
            [$stale, 'primary', 'test', 1, 2, 1]);
        $this->assertSame('guild_house_ownership_changed', $this->source->table('laac_bridge_commands')
            ->where('id', $stale)->value('result_code'));
        $this->assertSame(20, (int) $this->source->table('houses')->value('owner'));
    }

    #[DataProvider('successionEvidence')]
    public function test_bad_or_changed_succession_evidence_cannot_change_source_leadership(string $change): void
    {
        $this->source->table('account_bans')->insert(['account_id' => 1, 'expires_at' => 0,
            'banned_at' => 100, 'banned_by' => 99, 'reason' => 'Permanent']);
        $payload = ['mode' => 'system',
            'ban' => ['started' => '100', 'moderator' => '99', 'reason_hash' => hash('sha256', 'Permanent')],
            'candidates' => [['id' => '20', 'joined_at' => null]]];
        switch ($change) {
            case 'ban_removed':
                $this->source->table('account_bans')->delete();
                break;
            case 'ban_shortened':
                $this->source->table('account_bans')->update(['expires_at' => time() + 3600]);
                break;
            case 'reason_changed':
                $this->source->table('account_bans')->update(['reason' => 'Different ban']);
                break;
            case 'malformed_ban':
                $payload['ban']['started'] = '100; DROP TABLE guilds';
                break;
            case 'missing_candidates':
                $payload['candidates'] = null;
                break;
            case 'duplicate_candidates':
                $payload['candidates'][] = ['id' => '20', 'joined_at' => null];
                break;
            case 'foreign_candidate':
                $payload['candidates'] = [['id' => '99', 'joined_at' => null]];
                break;
        }
        $id = $this->command($payload);
        $this->execute($id);
        $this->assertSame('rejected', $this->source->table('laac_bridge_commands')->where('id', $id)->value('state'));
        $this->assertSame(10, (int) $this->source->table('guilds')->value('ownerid'));
        $this->assertSame(2, (int) $this->source->table('guild_membership')->where('player_id', 20)->value('rank_id'));
    }

    /** @return list<array{string}> */
    public static function successionEvidence(): array
    {
        return array_map(static fn ($case): array => [$case], ['ban_removed', 'ban_shortened', 'reason_changed',
            'malformed_ban', 'missing_candidates', 'duplicate_candidates', 'foreign_candidate']);
    }

    public function test_source_rechecks_level_fallback_and_accepts_known_tenure_priority(): void
    {
        $this->source->table('account_bans')->insert(['account_id' => 1, 'expires_at' => 0,
            'banned_at' => 100, 'banned_by' => 99, 'reason' => 'Permanent']);
        $this->source->table('players')->insert(['id' => 30, 'account_id' => 3, 'level' => 100]);
        $this->source->table('guild_membership')->insert(['player_id' => 30, 'guild_id' => 1,
            'rank_id' => 2, 'nick' => '']);
        $payload = ['mode' => 'system',
            'ban' => ['started' => '100', 'moderator' => '99', 'reason_hash' => hash('sha256', 'Permanent')],
            'candidates' => [['id' => '20', 'joined_at' => 1100], ['id' => '30', 'joined_at' => null]]];
        $id = $this->command($payload);
        $this->execute($id);
        $this->assertSame('candidate_changed', $this->source->table('laac_bridge_commands')->where('id', $id)
            ->value('result_code'));
        $payload['candidates'][1]['joined_at'] = 1200;
        $second = $this->command($payload);
        $this->execute($second);
        $this->assertSame('applied', $this->source->table('laac_bridge_commands')->where('id', $second)
            ->value('state'));
        $this->assertSame(20, (int) $this->source->table('guilds')->value('ownerid'));
    }

    public function test_runtime_transfer_changes_online_leaders_without_final_acknowledgement(): void
    {
        $this->installGuildRuntimeSql($this->source);
        $id = $this->command();
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['operation' => 'guild.leadership.v2']);
        $this->source->table('players_online')->insert([['player_id' => 10], ['player_id' => 20]]);
        $this->source->statement('CALL laac_bridge_guild_lifecycle_v2(?,?,?,?,?,?)', [$id, 'primary', 'test', 1, 1, 1]);
        $this->assertSame(20, $this->source->table('guilds')->value('ownerid'));
        $this->assertSame('queued', $this->source->table('laac_bridge_commands')->value('state'));
        $this->assertSame('leadership_transferred',
            $this->source->table('laac_bridge_guild_executions')->value('source_code'));
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['expires_at' => time() - 1]);
        $this->source->statement('CALL laac_bridge_guild_lifecycle_v2(?,?,?,?,?,?)', [$id, 'primary', 'test', 1, 1, 1]);
        $this->assertSame('runtime_pending', $this->source->table('laac_bridge_commands')->value('result_code'));
    }

    public function test_runtime_dissolution_preserves_former_recipients_and_accepts_online_members(): void
    {
        $this->installGuildRuntimeSql($this->source);
        $id = $this->command(['action' => 'dissolve', 'target_id' => '0',
            'target_account' => '0', 'target_rank' => '0']);
        $this->source->table('laac_bridge_commands')->where('id', $id)->update(['operation' => 'guild.dissolve.v2']);
        $this->source->table('players_online')->insert(['player_id' => 20]);
        $this->source->statement('CALL laac_bridge_guild_lifecycle_v2(?,?,?,?,?,?)', [$id, 'primary', 'test', 1, 1, 1]);
        $this->assertSame(0, $this->source->table('guilds')->count());
        $this->assertSame(2, $this->source->table('laac_bridge_guild_notifications')->count());
        $this->assertSame('runtime_pending', $this->source->table('laac_bridge_commands')->value('result_code'));
        $this->source->statement('CALL laac_bridge_guild_lifecycle_v2(?,?,?,?,?,?)', [$id, 'primary', 'test', 1, 1, 1]);
        $this->assertSame(1, $this->source->table('laac_bridge_guild_executions')->count());
    }

    /** @param array<string, mixed> $overrides */
    private function command(array $overrides = []): string
    {
        $payload = json_encode(['mode' => 'user', 'action' => 'transfer', 'guild_id' => '1', 'guild_created' => '1000',
            'guild_owner' => '10', 'owner_account' => '1', 'target_id' => '20', 'target_account' => '2',
            'target_rank' => '2', 'ban' => null, 'candidates' => [], ...$overrides], JSON_THROW_ON_ERROR);
        $id = (string) Str::ulid();
        $operation = ($overrides['mode'] ?? '') === 'admin' ? 'guild.lifecycle.admin.v1'
            : (($overrides['action'] ?? '') === 'dissolve' ? 'guild.dissolve.v1' : 'guild.leadership.v1');
        (new DatabaseBridgeTransport($this->source))->send(new GameBridgeCommandData($id, 'primary', 'test',
            $operation, $payload, hash('sha256', $payload), time(), time() + 120));

        return $id;
    }

    private function execute(string $id, bool $offline = true, bool $adminAllowed = true): void
    {
        $this->source->statement('CALL laac_bridge_guild_lifecycle_v1(?, ?, ?, ?, ?, ?)',
            [$id, 'primary', 'test', 1, (int) $offline, (int) $adminAllowed]);
    }
}
