<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Legacy;

use App\Application\GameGuild\Data\GuildCreationData;
use App\Application\GameGuild\Data\GuildRecruitmentRequirementsData;
use App\Domain\GameGuild\GuildActionRejectedException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use stdClass;

final readonly class LegacyGuildAdmission
{
    private const PERMANENT_PREMIUM_DAYS = 65535;

    private const ACCOUNT_BAN = 3;

    public function __construct(private int $world) {}

    /**
     * Resolve roles against the current guild incarnation and character ownership in a single snapshot.
     *
     * @param  list<string>  $accounts
     * @return array<array-key, string>
     */
    public function roles(Connection $connection, string $guild, array $accounts, int $createdAt): array
    {
        $members = $connection->table('players as p')->join('accounts as a', 'a.id', '=', 'p.account_id')
            ->leftJoin('guild_ranks as r', 'r.id', '=', 'p.rank_id')
            ->join('guilds as g', function ($join) {
                $join->on('g.world_id', '=', 'p.world_id')->where(function ($membership) {
                    $membership->on('g.ownerid', '=', 'p.id')->orOn('g.id', '=', 'r.guild_id');
                });
            })
            ->where('g.id', $guild)->where('g.creationdata', $createdAt)->where('g.world_id', $this->world)
            ->whereIn('p.account_id', $accounts)->where('p.deleted', 0)->where('p.group_id', 1)
            ->where('a.group_id', 1)->where('a.id', '<>', 1)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bans as b')->whereColumn('b.value', 'a.id')
                ->where('b.type', self::ACCOUNT_BAN)->where('b.active', 1)
                ->where(fn ($ban) => $ban->where('b.expires', '<=', 0)->orWhere('b.expires', '>', time())))
            ->get(['p.id', 'g.ownerid', 'r.level']);
        $roles = [];
        foreach ($members as $member) {
            $roles[$member->id] = match (true) {
                (int) $member->id === (int) $member->ownerid => 'leader',
                (int) $member->level === 2 => 'vice_leader',
                default => 'member',
            };
        }

        return $roles;
    }

    /** Validate the source identity and native premium clock before submitting a recruitment request. */
    public function assertCandidate(Connection $connection, GuildRecruitmentRequirementsData $request): void
    {
        $candidate = $this->candidate($connection, $request->characterId, $request->accountId)->first();
        if ($candidate === null) {
            throw new GuildActionRejectedException('The character or its ownership has changed.');
        }
        if ((int) $candidate->level < $request->minimumLevel) {
            throw new GuildActionRejectedException('The selected character does not meet the recruitment level.');
        }
        if ($request->premiumRequired && ! $this->hasPremium($candidate, time())) {
            throw new GuildActionRejectedException('Premium is required to join this guild.');
        }
    }

    /** Preview uses the same source predicates as the final transaction. */
    public function assertFounder(Connection $connection, GuildCreationData $request): void
    {
        $player = $this->candidate($connection, $request->characterId, $request->accountId)->first();
        $this->checkFounder($connection, $request, $player);
    }

    /** The engine's oncreate_guilds trigger creates the ranks as part of this transaction. */
    public function create(Connection $connection, GuildCreationData $request): string
    {
        return $connection->transaction(function () use ($connection, $request): string {
            // Serialize leadership limits across founders belonging to the same account.
            $connection->table('accounts')->where('id', $request->accountId)->lockForUpdate()->first(['id']);
            $player = $this->candidate($connection, $request->characterId, $request->accountId)->lockForUpdate()->first();
            $this->checkFounder($connection, $request, $player);
            if ((int) $player->online !== 0) {
                throw new GuildActionRejectedException('The selected character must be offline and without a guild.');
            }
            if ($connection->table('guilds')->where('world_id', $this->world)->where('name', $request->name)->exists()) {
                throw new GuildActionRejectedException('This guild name is already in use.');
            }
            $id = $connection->table('guilds')->insertGetId([
                'world_id' => $this->world, 'name' => $request->name, 'ownerid' => $request->characterId,
                'creationdata' => $request->createdAt, 'checkdata' => 0, 'motd' => '',
            ]);
            $rank = $connection->table('guild_ranks')->where('guild_id', $id)->where('level', 3)->sole();
            $connection->table('players')->where('id', $request->characterId)
                ->update(['rank_id' => $rank->id, 'guildnick' => '']);

            return (string) $id;
        });
    }

    /**
     * Restrict all operations to a linked ordinary character and account in the configured world.
     * Account 1 belongs to the stock built-in Account Manager.
     */
    private function candidate(Connection $connection, string $character, string $account): Builder
    {
        return $connection->table('players as p')->join('accounts as a', 'a.id', '=', 'p.account_id')
            ->where('p.world_id', $this->world)->where('p.id', $character)->where('p.account_id', $account)
            ->where('a.id', '<>', 1)->where('a.group_id', 1)->where('p.group_id', 1)->where('p.deleted', 0)
            ->select(['p.*', 'a.premdays', 'a.lastday']);
    }

    /** Stock 3777 starts aging finite premium on first use and retains permanent premium indefinitely. */
    private function hasPremium(stdClass $player, int $timestamp): bool
    {
        $days = (int) $player->premdays;

        return $days === self::PERMANENT_PREMIUM_DAYS || ($days > 0
            && ((int) $player->lastday === 0 || (int) $player->lastday + $days * 86400 > $timestamp));
    }

    /**
     * @phpstan-assert stdClass $player
     *
     * @throws GuildActionRejectedException If source identity or configured founding policy rejects the founder.
     * @throws QueryException If the guild count or current ban cannot be read.
     */
    private function checkFounder(Connection $connection, GuildCreationData $request, ?stdClass $player): void
    {
        if ($player === null || (int) $player->level < $request->minimumLevel) {
            throw new GuildActionRejectedException('The selected character does not meet guild creation requirements.');
        }
        if ((int) $player->rank_id !== 0 || (! $request->allowOnlinePreview && (int) $player->online !== 0)) {
            throw new GuildActionRejectedException('The selected character must be offline and without a guild.');
        }
        $this->checkFounderPremiumAndAge($player, $request);
        if ($connection->table('bans')->where('type', self::ACCOUNT_BAN)->where('value', $request->accountId)
            ->where('active', 1)->where(fn ($ban) => $ban->where('expires', '<=', 0)
            ->orWhere('expires', '>', $request->createdAt))->exists()) {
            throw new GuildActionRejectedException('The game account is banned.');
        }
        $led = $connection->table('guilds as g')->join('players as p', 'p.id', '=', 'g.ownerid')
            ->where('g.world_id', $this->world)->where('p.account_id', $request->accountId)->count();
        if ($led >= $request->maximumLed) {
            throw new GuildActionRejectedException('The account has reached its guild leadership limit.');
        }
    }

    /** Positive age limits require a known creation date, which custom datapacks may supply. */
    private function checkFounderPremiumAndAge(stdClass $player, GuildCreationData $request): void
    {
        if ($request->premiumRequired && ! $this->hasPremium($player, $request->createdAt)) {
            throw new GuildActionRejectedException('Premium is required to create a guild.');
        }
        if ($request->minimumAgeDays > 0 && ((int) ($player->create_date ?? 0) <= 0
            || (int) $player->create_date > $request->createdAt - $request->minimumAgeDays * 86400)) {
            throw new GuildActionRejectedException('The selected character is too new to create a guild.');
        }
    }
}
