<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

/** A non-negative skill value; progress is an optional exact integer used only to break ties. */
final readonly class GameCharacterSkillData
{
    public function __construct(public string $key, public int $value, public ?string $progress = null) {}
}
