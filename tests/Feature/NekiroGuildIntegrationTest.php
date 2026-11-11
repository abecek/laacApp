<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameGuild\Data\GuildCreationData;
use App\Application\GameGuild\Data\GuildRecruitmentRequirementsData;
use App\Domain\GameGuild\GuildActionRejectedException;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroGuildAuthority;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroGuildCreator;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroGuildLifecycleReader;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroGuildReader;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroGuildRecruitmentEligibility;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class NekiroGuildIntegrationTest extends TestCase
{
    private Connection $source;

    protected function setUp(): void
    {
        parent::setUp();
        // An isolated named SQLite connection: never touch the operator's configured game database.
        config()->set('database.connections.guild_fixture', ['driver' => 'sqlite', 'database' => ':memory:',
            'prefix' => '', 'foreign_key_constraints' => true]);
        $this->source = DB::connection('guild_fixture');
        $schema = Schema::connection('guild_fixture');
        $schema->create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('premium_ends_at')->default(0);
        });
        $schema->create('players', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->default('Source Member');
            $table->unsignedInteger('account_id');
            $table->unsignedInteger('level')->default(25);
            $table->unsignedInteger('group_id')->default(1);
            $table->unsignedInteger('deletion')->default(0);
            $table->unsignedInteger('deleted')->default(0);
            $table->unsignedBigInteger('create_date')->default(0);
        });
        $schema->create('guilds', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('ownerid')->unique();
            $table->unsignedBigInteger('creationdata');
            $table->string('motd')->default('');
        });
        $schema->create('guild_ranks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('guild_id');
            $table->string('name');
            $table->unsignedInteger('level');
        });
        $schema->create('guild_membership', function (Blueprint $table): void {
            $table->unsignedInteger('player_id')->primary();
            $table->unsignedInteger('guild_id');
            $table->unsignedInteger('rank_id');
            $table->string('nick')->default('');
        });
        $schema->create('guild_invites', function (Blueprint $table): void {
            $table->unsignedInteger('player_id');
            $table->unsignedInteger('guild_id');
            $table->primary(['player_id', 'guild_id']);
        });
        $schema->create('guild_wars', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('guild1');
            $table->unsignedInteger('guild2');
            $table->unsignedInteger('status');
            $table->unsignedBigInteger('ended')->default(0);
        });
        foreach (['players_online' => 'player_id', 'account_bans' => 'account_id'] as $table => $field) {
            $schema->create($table, function (Blueprint $blueprint) use ($field, $table): void {
                $blueprint->unsignedInteger($field)->primary();
                $blueprint->unsignedBigInteger('expires_at')->default(0);
                if ($table === 'account_bans') {
                    $blueprint->unsignedBigInteger('banned_at')->default(0);
                    $blueprint->unsignedInteger('banned_by')->default(0);
                    $blueprint->string('reason')->default('');
                }
            });
        }
        $this->source->table('accounts')->insert(['id' => 1, 'premium_ends_at' => time() + 86400]);
        $this->source->table('players')->insert(['id' => 42, 'account_id' => 1, 'create_date' => time() - 864000]);
    }

    protected function tearDown(): void
    {
        DB::purge('guild_fixture');
        parent::tearDown();
    }

    public function test_offline_creation_writes_guild_ranks_and_leader_membership_atomically(): void
    {
        (new NekiroGuildCreator)->assertEligible($this->source, $this->request());
        $this->assertSame(0, $this->source->table('guilds')->count());
        $this->assertSame(0, $this->source->table('guild_membership')->count());
        $id = (new NekiroGuildCreator)->create($this->source, $this->request());
        $this->assertSame('1', $id);
        $this->assertSame(3, $this->source->table('guild_ranks')->count());
        $membership = $this->source->table('guild_membership')->sole();
        $this->assertSame(42, $membership->player_id);
        $this->assertSame(3, $this->source->table('guild_ranks')->where('id', $membership->rank_id)->value('level'));
        $snapshot = (new NekiroGuildReader)->read($this->source, 'guilds', 100);
        $this->assertSame('42', $snapshot->datasets['memberships'][0]['character_id']);
        $this->assertSame('1', $snapshot->datasets['guilds'][0]['external_id']);
    }

    public function test_existing_engine_rank_trigger_is_not_duplicated(): void
    {
        $this->source->statement('CREATE TRIGGER guild_ranks_fixture AFTER INSERT ON guilds BEGIN '
            ."INSERT INTO guild_ranks (guild_id, name, level) VALUES (NEW.id, 'Leader', 3); "
            ."INSERT INTO guild_ranks (guild_id, name, level) VALUES (NEW.id, 'Vice', 2); "
            ."INSERT INTO guild_ranks (guild_id, name, level) VALUES (NEW.id, 'Member', 1); END");
        (new NekiroGuildCreator)->create($this->source, $this->request());
        $this->assertSame(3, $this->source->table('guild_ranks')->count());
    }

    #[DataProvider('rejections')]
    public function test_changed_source_eligibility_rejects_without_partial_guild_data(string $condition): void
    {
        match ($condition) {
            'level' => $this->source->table('players')->update(['level' => 19]),
            'staff' => $this->source->table('players')->update(['group_id' => 4]),
            'unknown-group' => $this->source->table('players')->update(['group_id' => 0]),
            'deleted' => $this->source->table('players')->update(['deleted' => 1]),
            'deletion' => $this->source->table('players')->update(['deletion' => 123]),
            'premium' => $this->source->table('accounts')->update(['premium_ends_at' => 0]),
            'age' => $this->source->table('players')->update(['create_date' => time()]),
            'online' => $this->source->table('players_online')->insert(['player_id' => 42]),
            'banned' => $this->source->table('account_bans')->insert(['account_id' => 1, 'expires_at' => 0]),
            default => throw new RuntimeException('Unknown fixture.'),
        };
        try {
            (new NekiroGuildCreator)->assertEligible($this->source, $this->request());
            $this->fail('Read-only preview should reject the same source condition.');
        } catch (GuildActionRejectedException) {
            $this->assertSame(0, $this->source->table('guilds')->count());
        }
        try {
            (new NekiroGuildCreator)->create($this->source, $this->request());
            $this->fail('Source eligibility should reject creation.');
        } catch (GuildActionRejectedException) {
            $this->assertSame(0, $this->source->table('guilds')->count());
            $this->assertSame(0, $this->source->table('guild_ranks')->count());
            $this->assertSame(0, $this->source->table('guild_membership')->count());
        }
    }

    public function test_authority_uses_actual_owner_not_a_rank_named_leader(): void
    {
        (new NekiroGuildCreator)->create($this->source, $this->request());
        $authority = new NekiroGuildAuthority;
        $createdAt = $this->source->table('guilds')->value('creationdata');
        $this->assertSame('leader', $authority->role($this->source, '1', ['1'], $createdAt));
        $this->assertSame('outsider', $authority->role($this->source, '1', ['1'], $createdAt + 1));
        $this->source->table('players')->insert(['id' => 43, 'account_id' => 2]);
        $this->source->table('guilds')->update(['ownerid' => 43]);
        $this->assertSame('member', $authority->role($this->source, '1', ['1'], $createdAt));
        $rank = $this->source->table('guild_ranks')->where('level', 2)->value('id');
        $this->source->table('guild_membership')->update(['rank_id' => $rank]);
        $this->assertSame('vice_leader', $authority->role($this->source, '1', ['1'], $createdAt));
        $this->source->table('account_bans')->insert(['account_id' => 1, 'expires_at' => 0]);
        $this->assertSame('outsider', $authority->role($this->source, '1', ['1'], $createdAt));
    }

    public function test_reader_rejects_a_truncated_snapshot_instead_of_publishing_partial_data(): void
    {
        (new NekiroGuildCreator)->create($this->source, $this->request());
        $this->expectException(RuntimeException::class);
        (new NekiroGuildReader)->read($this->source, 'guilds', 1);
    }

    public function test_source_authority_keeps_member_roles_separate_on_the_same_account(): void
    {
        (new NekiroGuildCreator)->create($this->source, $this->request());
        $createdAt = $this->source->table('guilds')->value('creationdata');
        $rank = $this->source->table('guild_ranks')->where('level', 1)->value('id');
        foreach ([43, 44, 45] as $characterId) {
            $this->source->table('players')->insert(['id' => $characterId, 'account_id' => 1]);
        }
        $this->source->table('guild_membership')->insert([
            ['player_id' => 43, 'guild_id' => 1, 'rank_id' => $rank],
            ['player_id' => 44, 'guild_id' => 1, 'rank_id' => $rank],
        ]);
        $this->source->table('players')->where('id', 44)->update(['deletion' => 123]);
        $authority = new NekiroGuildAuthority;
        $roles = $authority->characterRoles($this->source, '1', ['1'], $createdAt);
        $this->assertSame('leader', $roles[42]);
        $this->assertSame('member', $roles[43]);
        $this->assertArrayNotHasKey(44, $roles);
        $this->assertArrayNotHasKey(45, $roles);
        $this->assertSame([], $authority->characterRoles($this->source, '1', ['2'], $createdAt));
        $this->assertSame([], $authority->characterRoles($this->source, '1', ['1'], $createdAt + 1));
    }

    public function test_lifecycle_reader_returns_current_source_members_bans_and_exact_incarnation(): void
    {
        $request = $this->request();
        $id = (new NekiroGuildCreator)->create($this->source, $request);
        $this->source->table('accounts')->insert(['id' => 2]);
        $this->source->table('players')->insert(['id' => 50, 'account_id' => 2, 'level' => 99]);
        $vice = $this->source->table('guild_ranks')->where('guild_id', $id)->where('level', 2)->value('id');
        $this->source->table('guild_membership')->insert(['player_id' => 50, 'guild_id' => $id,
            'rank_id' => $vice, 'nick' => '']);
        $this->source->table('account_bans')->insert(['account_id' => 1, 'expires_at' => 0,
            'banned_at' => 100, 'banned_by' => 50, 'reason' => 'Permanent']);
        $reader = new NekiroGuildLifecycleReader;
        $snapshot = $reader->read($this->source, $id, $request->createdAt, 100);
        $this->assertNotNull($snapshot);
        $this->assertCount(2, $snapshot->members);
        $this->assertSame('42', $snapshot->owner);
        $this->assertFalse($snapshot->member('42')['eligible']);
        $this->assertTrue($snapshot->member('50')['eligible']);
        $this->assertSame(99, $snapshot->member('50')['level']);
        $this->assertSame(['started' => '100', 'moderator' => '50', 'reason_hash' => hash('sha256', 'Permanent')],
            $snapshot->permanentBan);
        $this->assertNull($reader->read($this->source, $id, $request->createdAt + 1, 100));
        $this->expectException(RuntimeException::class);
        $reader->read($this->source, $id, $request->createdAt, 1);
    }

    #[DataProvider('recruitmentConditions')]
    public function test_recruitment_checks_current_premium_and_level_without_source_writes(string $condition,
        ?string $expected): void
    {
        if (in_array($condition, ['no_premium', 'optional_premium'], true)) {
            $this->source->table('accounts')->update(['premium_ends_at' => 0]);
        } elseif ($condition === 'expired_premium') {
            $this->source->table('accounts')->update(['premium_ends_at' => time() - 1]);
        } elseif ($condition === 'low_level') {
            $this->source->table('players')->update(['level' => 19]);
        } elseif ($condition === 'at_minimum') {
            $this->source->table('players')->update(['level' => 20]);
        } elseif ($condition === 'online') {
            $this->source->table('players_online')->insert(['player_id' => 42]);
        } elseif ($condition === 'deleted') {
            $this->source->table('players')->update(['deleted' => 1]);
        }
        $requirements = new GuildRecruitmentRequirementsData('42', $condition === 'owner_changed' ? '2' : '1',
            20, $condition !== 'optional_premium');
        $this->source->enableQueryLog();
        try {
            (new NekiroGuildRecruitmentEligibility)->assertEligible($this->source, $requirements);
            $this->assertNull($expected);
        } catch (GuildActionRejectedException $exception) {
            $this->assertSame($expected, $exception->getMessage());
        }
        $queries = $this->source->getQueryLog();
        $this->source->disableQueryLog();
        $this->assertCount(1, $queries);
        $this->assertStringStartsWith('select ', $queries[0]['query']);
    }

    /** @return list<array{string, string|null}> */
    public static function recruitmentConditions(): array
    {
        $premium = 'Premium is required to join this guild.';
        $ownership = 'The character or its ownership has changed.';

        return [['eligible', null], ['no_premium', $premium], ['expired_premium', $premium],
            ['optional_premium', null], ['low_level', 'The selected character does not meet the recruitment level.'],
            ['at_minimum', null], ['online', null], ['owner_changed', $ownership], ['deleted', $ownership]];
    }

    /** @return list<array{string}> */
    public static function rejections(): array
    {
        return array_map(static fn (string $condition): array => [$condition],
            ['level', 'staff', 'unknown-group', 'deleted', 'deletion', 'premium', 'age', 'online', 'banned']);
    }

    /** Use the same source bounds as an operator-enabled premium/age policy. */
    private function request(): GuildCreationData
    {
        return new GuildCreationData('1', '42', 'Test Knights', time(), 20, true, 1, 1);
    }
}
