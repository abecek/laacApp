<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

final readonly class GameOnlineBatchData
{
    /** @param list<GameOnlineCharacterData> $characters */
    public function __construct(
        public array $characters,
        public ?GameSyncCursorData $nextCursor,
        public bool $complete,
    ) {}
}
