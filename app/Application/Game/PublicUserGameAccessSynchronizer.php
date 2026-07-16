<?php

declare(strict_types=1);

namespace App\Application\Game;

use App\Models\User;

class PublicUserGameAccessSynchronizer
{
    /**
     * Placeholder for the future TFS/game database account-login suspension.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function suspend(User $user): void
    {
        // Future game-db integration should block this user's mapped TFS account here.
    }
}
