<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

final readonly class PublicOnlineCharacterData
{
    public function __construct(public string $name, public int $level, public ?string $vocationName) {}
}
