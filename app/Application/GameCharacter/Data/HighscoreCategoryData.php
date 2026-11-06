<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

/** Engine-neutral public category; labels are translation keys, never SQL identifiers. */
final readonly class HighscoreCategoryData
{
    public function __construct(public string $key, public string $label) {}
}
