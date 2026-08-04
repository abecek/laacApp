<?php

declare(strict_types=1);

namespace App\Domain\GameDriver;

enum GameSyncStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
