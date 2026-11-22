<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionHold;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

final readonly class HouseCharacterDeletionGuard
{
    /**
     * Called under the same actor/character locks as bidding; escrow evidence must outlive its recipient.
     *
     * @throws ValidationException If a write-managed owner or financial reservation still depends on the character.
     * @throws QueryException If the ownership/reservation guard cannot be queried.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Laravel validation exception factory.
     */
    public function assertAvailable(GameCharacter $character): void
    {
        $houses = GameHouse::query()->where($character->only(['server_key', 'driver_key', 'driver_profile']));
        $held = HouseAuctionHold::query()->where('character_id', $character->id)
            ->whereNotIn('state', ['released', 'rejected', 'captured'])
            ->whereIn('auction_id', HouseAuction::query()->select('id')
                ->whereIn('house_id', (clone $houses)->select('id')))
            ->exists();
        $owned = config('game-houses.mode') === 'read_write'
            && $houses->where('owner_id', $character->external_character_id)->exists();
        $selling = HouseAuction::query()->where('seller_character_id', $character->id)
            ->whereNotNull('active_house_id')->exists();
        if ($held || $owned || $selling) {
            throw ValidationException::withMessages([
                'deletion' => __('Resolve house ownership and reserved auction funds before deleting this character.'),
            ]);
        }
    }
}
