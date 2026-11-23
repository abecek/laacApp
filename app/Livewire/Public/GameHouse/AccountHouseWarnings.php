<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameHouse;

use App\Application\GameHouse\ReadHouseOwnership;
use App\Application\GameHouse\Rent\HouseRentConfiguration;
use App\Application\GameHouse\Rent\ReadGuildHousePremium;
use App\Models\GameHouse\GameHouse;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class AccountHouseWarnings extends Component
{
    /** Read the current user's scoped houses on every render instead of accepting public IDs. */
    public function render(
        ReadHouseOwnership $ownership,
        HouseRentConfiguration $rent,
        ReadGuildHousePremium $premium,
    ): View {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 403);
        $enabled = $rent->isEnabled();
        $accountHouses = $ownership->getAccountHouses($user);
        $premiumCases = $rent->isOwnershipPremiumRequired()
            ? $accountHouses->keyBy('id')->map(fn (GameHouse $house) => $premium->getCurrent($house))->filter()
            : collect();
        $houses = $accountHouses->filter(fn (GameHouse $house): bool => ($enabled
            && in_array($house->activeRentBill?->state, ['overdue', 'review', 'awaiting_repossession'], true))
            || $house->possessionCases->contains('reason', 'premium') || $premiumCases->has($house->id));

        return view('livewire.public.game-house.account-house-warnings', [
            'houses' => $houses, 'rentEnabled' => $enabled, 'guildPremiumCases' => $premiumCases,
        ]);
    }
}
