<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

/** One public ranking row; exact experience/skill progress remain internal tie-breakers. */
final readonly class PublicCharacterHighscoreEntryData
{
    public function __construct(
        public int $position,
        public string $name,
        public int $level,
        public ?string $vocationName,
        public ?int $score = null,
    ) {}
}
