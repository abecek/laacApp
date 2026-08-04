<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

use DateTimeImmutable;

final readonly class GameOnlineCharacterData
{
    public function __construct(
        public GameCharacterData $character,
        public DateTimeImmutable $observedAt,
    ) {}
}
