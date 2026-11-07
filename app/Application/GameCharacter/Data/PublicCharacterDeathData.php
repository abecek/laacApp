<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

use Carbon\CarbonImmutable;

/** Publish no raw player name for an unresolved or ineligible killer. */
final readonly class PublicCharacterDeathData
{
    public function __construct(
        public string $victimName,
        public CarbonImmutable $diedAt,
        public int $level,
        public ?string $killerName,
        public PublicDeathCause $cause,
    ) {}
}
