<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

interface GameAccountPasswordUpdaterInterface
{
    public function updateGameAccountPassword(GameAccountPasswordChangeRequest $request): void;
}
