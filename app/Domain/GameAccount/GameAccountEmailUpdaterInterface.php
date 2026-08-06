<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

interface GameAccountEmailUpdaterInterface
{
    public function updateGameAccountEmail(GameAccountEmailChangeRequest $request): void;
}
