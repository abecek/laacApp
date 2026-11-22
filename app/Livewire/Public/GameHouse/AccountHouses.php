<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameHouse;

use App\Application\GameHouse\ReadHouseOwnership;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Livewire\Component;

final class AccountHouses extends Component
{
    /**
     * Resolve the current authenticated actor on every hydration; public properties cannot choose another account.
     *
     * @throws QueryException If private ownership cannot be read.
     * @throws InvalidArgumentException If the default public world configuration is invalid.
     */
    public function render(ReadHouseOwnership $ownership): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->email_verified_at !== null
            && $user->status === PublicUserStatus::Active, 403);

        return view('livewire.public.game-house.account-houses', ['houses' => $ownership->getAccountHouses($user)]);
    }
}
