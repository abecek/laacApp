<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

/** One public level-ranking row; experience remains an internal tie-breaker. */
final readonly class PublicCharacterHighscoreEntryData
{
    public function __construct(
        public int $position,
        public string $name,
        public int $level,
        public ?string $vocationName,
    ) {}
}
