<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Admin;

use App\Models\GameAccount\UserGameAccountLink;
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

        $owner = UserGameAccountLink::query()->join('users', 'users.id', '=', 'user_game_account_links.user_id')
            ->join('game_characters as member_character', function ($join): void {
                $join->on('member_character.external_account_id', '=', 'user_game_account_links.external_account_id');
                foreach (['server_key', 'driver_key', 'driver_profile'] as $field) {
                    $join->on('member_character.'.$field, '=', 'user_game_account_links.'.$field);
                }
            })->whereNull('member_character.source_missing_at')
            ->whereColumn('member_character.external_character_id', 'game_guild_memberships.character_id');
        foreach (['server_key', 'driver_key', 'driver_profile'] as $field) {
            $owner->whereColumn('user_game_account_links.'.$field, 'game_guild_memberships.'.$field);
        }
        $owner->orderBy('user_game_account_links.id')->limit(1);

        return $query->select('game_guild_memberships.*')
            ->addSelect(['character_name' => $character->limit(1), 'rank_name' => $rank->limit(1)])
            ->selectSub((clone $owner)->select('users.id'), 'public_user_id')
            ->selectSub((clone $owner)->select('users.nickname'), 'public_user_nickname');
    }
}
