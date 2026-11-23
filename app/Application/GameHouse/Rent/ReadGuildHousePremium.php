<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameHouse\ReadHouseOwnership;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;

final readonly class ReadGuildHousePremium
{
    public function __construct(private ReadHouseOwnership $ownership) {}

    /**
     * Select only an open case for the currently confirmed guild leader and house revision.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") The ownership key is shared with the writer.
     */
    public function getCurrent(GameHouse $house, ?GameGuild $guild = null): ?HousePossessionCase
    {
        $guild ??= $this->ownership->getOwningGuild($house);
        if ($guild === null) {
            return null;
        }
        $representative = $house->owner_kind === 'guild' ? $house->representative_id : $house->owner_id;
        if ($representative !== $guild->leader_id) {
            return null;
        }
        $key = AdvanceGuildHousePremium::key($house, $guild->external_id, $guild->leader_id);
        if ($house->relationLoaded('possessionCases')) {
            return $house->possessionCases->where('reason', AdvanceGuildHousePremium::REASON)
                ->where('ownership_key', $key)->whereIn('state', AdvanceGuildHousePremium::OPEN_STATES)
                ->sortByDesc('event_at')->first();
        }

        return $house->possessionCases()->where('reason', AdvanceGuildHousePremium::REASON)
            ->where('ownership_key', $key)->whereIn('state', AdvanceGuildHousePremium::OPEN_STATES)
            ->latest('event_at')->first();
    }
}
