<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameHouse;

use App\Application\GameHouse\Auctions\ListAccountHouseBids;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Livewire\Component;

final class AccountHouseBids extends Component
{
    /**
     * @throws QueryException If the local account history is unavailable.
     * @throws InvalidArgumentException If the configured visible row count is invalid.
     */
    public function render(ListAccountHouseBids $bids): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return view('livewire.public.game-house.account-house-bids', $bids->read($user));
    }
}
