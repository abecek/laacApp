<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Admin;

use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GuildLifecycleOperation;
use Illuminate\Database\Eloquent\Builder;

final readonly class ListAdminGuilds
{
    public function __construct(private GuildConfiguration $configuration) {}

    /** Read only local projections, including missing-source guilds, without resolving any game connection.
     * @return Builder<GameGuild>
     */
    public function query(): Builder
    {
        $leader = GameCharacter::query()->select('name')
            ->whereColumn('game_characters.external_character_id', 'game_guilds.leader_id')
            ->whereNull('game_guilds.source_missing_at');
        $owner = UserGameAccountLink::query()->select('user_id')->where('status', GameAccountLinkStatus::Active)
            ->whereExists(function ($query): void {
                $query->selectRaw('1')->from('game_characters as leader')
                    ->whereColumn('leader.external_character_id', 'game_guilds.leader_id')
                    ->whereColumn('leader.external_account_id', 'user_game_account_links.external_account_id');
                foreach (['server_key', 'driver_key', 'driver_profile'] as $field) {
                    $query->whereColumn('leader.'.$field, 'game_guilds.'.$field);
                }
            })->whereNull('game_guilds.source_missing_at');
        $members = GameGuildMembership::query()->selectRaw('COUNT(*)')
            ->whereColumn('game_guild_memberships.guild_id', 'game_guilds.external_id')
            ->whereNull('source_missing_at')->whereNull('game_guilds.source_missing_at');
        $wars = GameGuildWar::query()->selectRaw('COUNT(*)')->where('state', 'active')->whereNull('source_missing_at')
            ->where(fn ($query) => $query->whereColumn('guild_one_id', 'game_guilds.external_id')
                ->orWhereColumn('guild_two_id', 'game_guilds.external_id'))
            ->whereNull('game_guilds.source_missing_at')
            ->whereColumn('data->started', '>=', 'game_guilds.source_created_at');
        foreach (['server_key', 'driver_key', 'driver_profile'] as $field) {
            $leader->whereColumn('game_characters.'.$field, 'game_guilds.'.$field);
            $owner->whereColumn('user_game_account_links.'.$field, 'game_guilds.'.$field);
            $members->whereColumn('game_guild_memberships.'.$field, 'game_guilds.'.$field);
            $wars->whereColumn('game_guild_wars.'.$field, 'game_guilds.'.$field);
        }

        return GameGuild::query()->where($this->configuration->scope())->select('game_guilds.*')
            ->addSelect(['leader_name' => $leader->limit(1), 'leader_user_id' => $owner->limit(1),
                'members_total' => $members, 'active_wars' => $wars,
                'lifecycle_state' => GuildLifecycleOperation::query()->select('state')
                    ->whereColumn('active_guild_id', 'game_guilds.id')->limit(1),
                'dissolution_due_at' => GuildLifecycleOperation::query()->select('due_at')->where('action', 'dissolve')
                    ->whereColumn('active_guild_id', 'game_guilds.id')->limit(1)]);
    }
}
