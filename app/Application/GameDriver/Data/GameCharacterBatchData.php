<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

final readonly class GameCharacterBatchData
{
    /** @param list<GameCharacterData> $characters */
    public function __construct(
        public array $characters,
        public ?GameSyncCursorData $nextCursor,
        public bool $complete,
    ) {}
}
