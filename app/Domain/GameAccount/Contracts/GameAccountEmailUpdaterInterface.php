<?php

declare(strict_types=1);

namespace App\Domain\GameAccount\Contracts;

use App\Domain\GameAccount\GameAccountEmailChangeRequest;

interface GameAccountEmailUpdaterInterface
{
    public function updateGameAccountEmail(GameAccountEmailChangeRequest $request): void;
}
