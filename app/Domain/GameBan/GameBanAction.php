<?php

declare(strict_types=1);

namespace App\Domain\GameBan;

enum GameBanAction: string
{
    case Impose = 'impose';
    case Shorten = 'shorten';
    case Lift = 'lift';
}
