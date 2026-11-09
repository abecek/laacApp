<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

final readonly class GameGuildSnapshotData
{
    /** @param array<string, list<array<string, int|string|null>>> $datasets Normalized scalar source records. */
    public function __construct(public array $datasets) {}
}
