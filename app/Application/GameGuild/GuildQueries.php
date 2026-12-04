<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Application\GameBan\ReadPublicGameBan;
use App\Application\GameCharacter\Online\ReadPublicOnlineSnapshot;
use App\Application\GameCharacter\PublicCharacterEligibility;
use App\Application\GameGuild\Data\PublicGuildMemberData;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GameGuildRank;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use PDOException;
use Throwable;

/**
 * Documented propagated exception imports count toward PHPMD coupling without adding runtime dependencies.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class GuildQueries
{
    public function __construct(
        private GuildConfiguration $configuration,
        private PublicCharacterEligibility $characters,
        private ReadPublicOnlineSnapshot $online,
        private ReadPublicGameBan $bans,
    ) {}

    /** @return Builder<GameGuild> */
    public function guilds(): Builder
    {
        return GameGuild::query()->where($this->configuration->scope())->whereNull('source_missing_at')
            ->whereNull('deleted_at');
    }

    /** Count all current source memberships, including members not yet imported or hidden from public lists. */
    public function memberCount(GameGuild $guild): int
    {
        return GameGuildMembership::query()->where($this->configuration->scope())
            ->where('guild_id', $guild->external_id)->whereNull('source_missing_at')->count();
    }

    /**
     * Apply literal prefix search with bindings and escaped LIKE metacharacters.
     *
     * @return LengthAwarePaginator<int, GameGuild>
     *
     * @throws QueryException If the local catalog cannot be queried.
     */
    public function page(string $query, int $page, int $perPage): LengthAwarePaginator
    {
        $query = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($query)));

        return $this->catalog()->when($query !== '', fn ($builder) => $builder->whereRaw(
            "name_normalized LIKE ? ESCAPE '!'", [$query.'%']))->orderBy('name_normalized')->orderBy('id')
            ->paginate($this->pageSize($perPage), ['*'], 'page', max(1, min(100000, $page)));
    }

    /**
     * Hide unimported, protected, deleted and portal-hidden members without making account ownership a prerequisite.
     *
     * @return Builder<GameCharacter>
     */
    public function members(GameGuild $guild): Builder
    {
        return $this->characters->queryForServer($guild->server_key)
            ->where('game_characters.driver_key', $guild->driver_key)
            ->where('game_characters.driver_profile', $guild->driver_profile)
            ->whereExists(function ($query) use ($guild): void {
                $query->selectRaw('1')->from('game_guild_memberships as membership')
                    ->where('membership.guild_id', $guild->external_id)->whereNull('membership.source_missing_at');
                foreach (['server_key', 'driver_key', 'driver_profile'] as $field) {
                    $query->whereColumn('membership.'.$field, 'game_characters.'.$field);
                }
                $query->whereColumn('membership.character_id', 'game_characters.external_character_id');
            });
    }

    /**
     * Resolve titles/ranks in bounded page-level queries, never a source or per-member database lookup.
     *
     * @return LengthAwarePaginator<int, PublicGuildMemberData>
     *
     * @throws QueryException If a local membership page cannot be read.
     * @throws InvalidArgumentException If the default public world configuration is invalid.
     * @throws PDOException If the online-status read transaction cannot begin, commit or roll back.
     * @throws Throwable If the batch online-status reader propagates a transaction lifecycle failure.
     */
    public function memberPage(GameGuild $guild, int $page, int $size): LengthAwarePaginator
    {
        $members = $this->orderMembers($this->members($guild), $guild)
            ->paginate($this->pageSize($size), ['game_characters.*'], 'page', max(1, min(100000, $page)));
        $memberships = GameGuildMembership::query()->where($this->configuration->scope())
            ->where('guild_id', $guild->external_id)->whereNull('source_missing_at')
            ->whereIn('character_id', $members->getCollection()->pluck('external_character_id'))
            ->get()->keyBy('character_id');
        $rankIds = $memberships->map(fn ($membership) => $membership->data['rank_id'])->all();
        $ranks = GameGuildRank::query()->where($this->configuration->scope())
            ->where('guild_id', $guild->external_id)->whereNull('source_missing_at')
            ->whereIn('external_id', $rankIds)->get()->keyBy('external_id');
        $statuses = $this->online->statuses($members->getCollection()->pluck('external_character_id')->all());
        $bans = $this->bans->forCharacters($members->getCollection());
        $names = $this->characters->queryForServer($guild->server_key)
            ->whereIn('name_normalized', $members->getCollection()->pluck('name_normalized'))
            ->select('game_characters.name_normalized')->selectRaw('COUNT(*) as total')
            ->groupBy('game_characters.name_normalized')->pluck('total', 'name_normalized');

        return $members->through(static function (GameCharacter $character) use (
            $memberships, $ranks, $statuses, $names, $bans,
        ): PublicGuildMemberData {
            $membership = $memberships->get($character->external_character_id);
            $rank = $ranks->get($membership?->data['rank_id']);

            return new PublicGuildMemberData($character->name, $character->level, $character->vocation_name,
                (string) ($rank?->data['name'] ?? ''), (string) ($membership?->data['nick'] ?? ''),
                (int) $names->get($character->name_normalized, 0) === 1
                    ? public_route('characters.show', ['characterName' => $character->name]) : null,
                $statuses[$character->external_character_id] ?? ($statuses === null ? null : false),
                $bans[$character->external_account_id] ?? false);
        });
    }

    /**
     * Never expose a protected/hidden leader through an otherwise public guild page.
     *
     * @return array{name: string, url: string|null}|null
     *
     * @throws QueryException If public leader eligibility cannot be read.
     */
    public function leader(GameGuild $guild): ?array
    {
        $leader = $this->characters->queryForServer($guild->server_key)
            ->where('driver_key', $guild->driver_key)->where('driver_profile', $guild->driver_profile)
            ->where('external_character_id', $guild->leader_id)->first();
        if ($leader === null) {
            return null;
        }
        $unique = $this->characters->queryForServer($guild->server_key)
            ->where('name_normalized', $leader->name_normalized)->count() === 1;

        return ['name' => $leader->name,
            'url' => $unique ? public_route('characters.show', ['characterName' => $leader->name]) : null];
    }

    /** Return only the supported public page sizes, never an unbounded caller-provided LIMIT. */
    public function pageSize(int $size): int
    {
        return in_array($size, [25, 50, 100], true) ? $size : 25;
    }

    /**
     * Apply shared rank/first-observed ordering before pagination to an already-authorized character query.
     *
     * @param  Builder<GameCharacter>  $query
     * @return Builder<GameCharacter>
     */
    public function orderMembers(Builder $query, GameGuild $guild): Builder
    {
        return $query
            ->join('game_guild_memberships as sorted_membership', function ($join) use ($guild): void {
                $join->on('sorted_membership.character_id', '=', 'game_characters.external_character_id')
                    ->where('sorted_membership.guild_id', $guild->external_id)
                    ->whereNull('sorted_membership.source_missing_at');
                foreach (['server_key', 'driver_key', 'driver_profile'] as $field) {
                    $join->on('sorted_membership.'.$field, '=', 'game_characters.'.$field);
                }
            })
            ->orderByDesc(GameGuildRank::query()->select('data->level')->where($this->configuration->scope())
                ->where('guild_id', $guild->external_id)->whereNull('source_missing_at')
                ->whereColumn('external_id', 'sorted_membership.data->rank_id')->limit(1))
            ->orderBy('sorted_membership.created_at')->orderBy('game_characters.name_normalized')
            ->orderBy('game_characters.id');
    }

    /** Count source memberships and resolve visible leaders without a per-card lookup.
     * @return Builder<GameGuild>
     */
    private function catalog(): Builder
    {
        $scope = $this->configuration->scope();
        $leader = $this->characters->queryForServer($scope['server_key'])->select('game_characters.name')
            ->whereColumn('game_characters.external_character_id', 'game_guilds.leader_id');
        $members = GameGuildMembership::query()->selectRaw('COUNT(*)')->whereNull('source_missing_at')
            ->whereColumn('game_guild_memberships.guild_id', 'game_guilds.external_id');
        foreach (['server_key', 'driver_key', 'driver_profile'] as $field) {
            $leader->whereColumn('game_characters.'.$field, 'game_guilds.'.$field);
            $members->whereColumn('game_guild_memberships.'.$field, 'game_guilds.'.$field);
        }

        $average = $this->characters->queryForServer($scope['server_key'])->select([])
            ->selectRaw('AVG(game_characters.level)')
            ->whereColumn('game_characters.driver_key', 'game_guilds.driver_key')
            ->whereColumn('game_characters.driver_profile', 'game_guilds.driver_profile')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')->from('game_guild_memberships as average_membership')
                    ->whereColumn('average_membership.guild_id', 'game_guilds.external_id')
                    ->whereColumn('average_membership.character_id', 'game_characters.external_character_id')
                    ->whereNull('average_membership.source_missing_at');
                foreach (['server_key', 'driver_key', 'driver_profile'] as $field) {
                    $query->whereColumn('average_membership.'.$field, 'game_guilds.'.$field);
                }
            });

        return $this->guilds()->select('game_guilds.*')
            ->addSelect(['leader_name' => $leader->limit(1), 'members_total' => $members, 'average_level' => $average]);
    }
}
