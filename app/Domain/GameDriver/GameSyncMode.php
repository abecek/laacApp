<?php

declare(strict_types=1);

namespace App\Domain\GameDriver;

enum GameSyncMode: string
{
    case Bulk = 'bulk';
    case Delta = 'delta';
    case Snapshot = 'snapshot';
}
