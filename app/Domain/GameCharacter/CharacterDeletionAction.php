<?php

declare(strict_types=1);

namespace App\Domain\GameCharacter;

enum CharacterDeletionAction: string
{
    case Mark = 'mark';
    case Cancel = 'cancel';
    case Purge = 'purge';
}
