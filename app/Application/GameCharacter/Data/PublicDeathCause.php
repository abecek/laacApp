<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

enum PublicDeathCause
{
    case Player;
    case Monster;
    case Environment;
    case Unknown;
}
