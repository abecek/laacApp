<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GameGuildRank;
use Illuminate\Database\Eloquent\Builder;

final readonly class ListAdminGuildMembers
{
    /**
     * Resolve names/rank labels with scoped subqueries, including nonpublic members for authorized moderation.
     *
     * @param  Builder<GameGuildMembership>  $query
     * @return Builder<GameGuildMembership>
     */
    public function decorate(Builder $query): Builder
    {
        $character = GameCharacter::query()->select('name')->whereNull('source_missing_at')
            ->whereColumn('game_characters.external_character_id', 'game_guild_memberships.character_id');
        $rank = GameGuildRank::query()->select('data->name')->whereNull('source_missing_at')
            ->whereColumn('game_guild_ranks.external_id', 'game_guild_memberships.data->rank_id')
            ->whereColumn('game_guild_ranks.guild_id', 'game_guild_memberships.guild_id');
        foreach (['server_key', 'driver_key', 'driver_profile'] as $field) {
            $character->whereColumn('game_characters.'.$field, 'game_guild_memberships.'.$field);
            $rank->whereColumn('game_guild_ranks.'.$field, 'game_guild_memberships.'.$field);
        }

        return $query->select('game_guild_memberships.*')
            ->addSelect(['character_name' => $character->limit(1), 'rank_name' => $rank->limit(1)]);
    }
}
