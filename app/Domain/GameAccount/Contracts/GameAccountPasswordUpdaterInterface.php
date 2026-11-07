<?php

declare(strict_types=1);

namespace App\Domain\GameAccount\Contracts;

use App\Domain\GameAccount\GameAccountPasswordChangeRequest;

interface GameAccountPasswordUpdaterInterface
{
    public function updateGameAccountPassword(GameAccountPasswordChangeRequest $request): void;
}
