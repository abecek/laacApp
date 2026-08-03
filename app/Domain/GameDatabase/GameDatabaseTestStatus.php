<?php

declare(strict_types=1);

namespace App\Domain\GameDatabase;

enum GameDatabaseTestStatus: string
{
    case Successful = 'successful';
    case Failed = 'failed';
    case NotApplicable = 'not_applicable';
}
