<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameCharacter\Admin\ListAdminGameCharacters;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final readonly class ReadAdminHouseOwners
{
    public function __construct(private ListAdminGameCharacters $adminCharacters) {}

    /**
     * Resolve the owning character or guild representative from the local source-scoped projection.
     *
     * @param  Builder<GameHouse>  $houses
     * @return Builder<GameHouse>
     */
    public function withNames(Builder $houses): Builder
    {
        $publicOwner = $this->adminCharacters->getOwnerQuery()
            ->select('users.id')->orderBy('user_game_account_links.id')->limit(1);

        $guild = GameGuild::query()
            ->whereColumn('server_key', 'game_houses.server_key')
            ->whereColumn('driver_key', 'game_houses.driver_key')
            ->whereColumn('driver_profile', 'game_houses.driver_profile')
            ->whereNull('source_missing_at')
            ->whereNull('deleted_at')
            ->whereRaw("external_id = CASE WHEN game_houses.owner_kind = 'guild' THEN game_houses.owner_id
                ELSE game_houses.guild_external_id END")
            ->whereNotNull('game_houses.owner_id')
            ->limit(1);

        return $houses->addSelect([
            'owner_character_name' => $this->characters()->select('name')->limit(1),
            'owner_public_user_id' => $this->characters()->selectSub($publicOwner, 'public_user_id')->limit(1),
            'owning_guild_name' => (clone $guild)->select('name'),
            'owning_guild_id' => $guild->select('id'),
        ]);
    }

    /**
     * Restrict the house list to matches against the same character identity displayed in the table.
     *
     * @param  Builder<GameHouse>  $houses
     * @return Builder<GameHouse>
     */
    public function search(Builder $houses, string $name): Builder
    {
        return $houses->whereExists($this->characters()->whereLike('name', '%'.$name.'%')->toBase());
    }

    /**
     * Limit current houses to characters on the selected account, including guild representatives.
     *
     * @param  Builder<GameHouse>  $houses
     * @return Builder<GameHouse>
     */
    public function forPublicUser(Builder $houses, User $user): Builder
    {
        $linkedAccount = $this->adminCharacters->getOwnerQuery()
            ->where('users.id', $user->id)
            ->where('user_game_account_links.status', GameAccountLinkStatus::Active);

        return $houses->whereNull('game_houses.source_missing_at')
            ->whereExists($this->characters()->whereExists($linkedAccount)->toBase());
    }

    /** @return Builder<GameCharacter> */
    private function characters(): Builder
    {
        return GameCharacter::query()
            ->whereColumn('server_key', 'game_houses.server_key')
            ->whereColumn('driver_key', 'game_houses.driver_key')
            ->whereColumn('driver_profile', 'game_houses.driver_profile')
            ->whereNull('source_missing_at')
            ->whereRaw("external_character_id = CASE WHEN game_houses.owner_kind = 'character'
                THEN game_houses.owner_id WHEN game_houses.owner_kind = 'guild'
                THEN game_houses.representative_id END");
    }
}
