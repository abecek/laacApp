<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

enum GameAccountLinkSelector: string
{
    case Id = 'id';
    case Nickname = 'nickname';
    case Email = 'email';
}
