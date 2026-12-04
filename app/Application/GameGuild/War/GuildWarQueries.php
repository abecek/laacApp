<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameGuild\GuildWarScoring;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GameGuildWarKill;
use App\Models\GameGuild\GuildWarAgreement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\QueryException;

final readonly class GuildWarQueries
{
    public function __construct(
        private GuildConfiguration $configuration,
        private GuildWarScoring $scoring,
    ) {}

    /** @return Builder<GameGuildWar> */
    public function wars(?GameGuild $guild = null): Builder
    {
        return GameGuildWar::query()->where($this->configuration->scope())->whereNull('source_missing_at')
            ->when($guild !== null, fn ($query) => $query->where(fn ($sides) => $sides
                ->where('guild_one_id', $guild->external_id)->orWhere('guild_two_id', $guild->external_id))
                ->where('data->started', '>=', (int) $guild->data['creationdata']));
    }

    /** @return Builder<GameGuildWarKill> */
    public function kills(GameGuildWar $war): Builder
    {
        return GameGuildWarKill::query()->where($this->configuration->scope())->where('war_id', $war->external_id)
            ->whereNull('source_missing_at');
    }

    /**
     * Resolve current linked owners by recorded name in the table query, without extra queries per frag.
     * These links identify current ownership, not proof of ownership at the time of the kill.
     * Ambiguous names, missing characters and inactive links deliberately yield no owner.
     *
     * @param  Builder<GameGuildWarKill>  $query
     * @return Builder<GameGuildWarKill>
     */
    public function withCharacterOwners(Builder $query): Builder
    {
        $query->select('game_guild_war_kills.*');
        foreach (['killer', 'target'] as $field) {
            $owner = GameCharacter::query()->selectRaw('CASE WHEN COUNT(DISTINCT users.id)=1 THEN MIN(users.id) END')
                ->join('user_game_account_links as owner_link', function (JoinClause $join): void {
                    $join->on('owner_link.external_account_id', '=', 'game_characters.external_account_id');
                    foreach (['server_key', 'driver_key', 'driver_profile'] as $key) {
                        $join->on('owner_link.'.$key, '=', 'game_characters.'.$key);
                    }
                })->join('users', 'users.id', '=', 'owner_link.user_id')
                ->where('owner_link.status', 'active')->whereNull('game_characters.source_missing_at')
                ->whereColumn('game_characters.name', 'game_guild_war_kills.data->'.$field);
            foreach (['server_key', 'driver_key', 'driver_profile'] as $key) {
                $owner->whereColumn('game_characters.'.$key, 'game_guild_war_kills.'.$key);
            }
            $query->selectSub($owner, $field.'_public_user_id');
        }

        return $query;
    }

    /**
     * Read both surviving participants once; a guild created after the war cannot be its historical participant.
     *
     * @return Collection<int, GameGuild>
     *
     * @throws QueryException If the local guild projection cannot be read.
     */
    public function participants(GameGuildWar $war): Collection
    {
        return GameGuild::query()->where($this->configuration->scope())
            ->where($war->only(['server_key', 'driver_key', 'driver_profile']))
            ->whereIn('external_id', [$war->guild_one_id, $war->guild_two_id])->whereNull('source_missing_at')
            ->where('source_created_at', '<=', (int) ($war->data['started'] ?? 0))->get();
    }

    /**
     * Calculate from the available recorded history, without fabricating an official source winner.
     *
     * @return array{one: int, two: int, outcome: string, policy: string}
     *
     * @throws QueryException If the local event projection cannot be read.
     */
    public function score(GameGuildWar $war): array
    {
        $counts = $this->kills($war)->selectRaw('guild_id, COUNT(*) as total')->groupBy('guild_id')
            ->pluck('total', 'guild_id');
        $one = (int) $counts->get($war->data['guild_one_id'], 0);
        $two = (int) $counts->get($war->data['guild_two_id'], 0);

        $agreement = GuildWarAgreement::withTrashed()->where($this->configuration->scope())->where('state', 'ended')
            ->where('external_war_id', $war->external_id)->where('identities->one->id', $war->guild_one_id)
            ->where('identities->two->id', $war->guild_two_id)->first();
        if ($agreement !== null && $agreement->started_at?->timestamp === (int) ($war->data['started'] ?? 0)) {
            return ['one' => $agreement->final_score['one'], 'two' => $agreement->final_score['two'],
                'outcome' => $agreement->outcome, 'policy' => $war->scoring_policy];
        }

        return ['one' => $one, 'two' => $two,
            'outcome' => $war->scoring_policy !== GuildWarScoring::VERSION || $war->source_missing_at !== null
                ? 'unverified'
                : ($war->state === 'ended' ? $this->scoring->outcome($one, $two) : 'ongoing'),
            'policy' => $war->scoring_policy];
    }
}
