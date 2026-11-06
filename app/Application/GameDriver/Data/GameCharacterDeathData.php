<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

use DateTimeImmutable;

/** One source row without a synthetic source identity or a guessed link to a guild war. */
final readonly class GameCharacterDeathData
{
    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") */
    public function __construct(
        public string $externalCharacterId,
        public DateTimeImmutable $diedAt,
        public int $level,
        public string $killerName,
        public bool $killerIsPlayer,
        public bool $inGlobalWindow,
    ) {}
}
