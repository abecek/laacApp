<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

final readonly class PublicCharacterSkillData
{
    public function __construct(public string $label, public int $value) {}
}
