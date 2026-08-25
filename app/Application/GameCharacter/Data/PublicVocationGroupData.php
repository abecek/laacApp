<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

/** One driver-resolved public vocation group available in a game world. */
final readonly class PublicVocationGroupData
{
    public function __construct(
        public string $key,
        public string $name,
    ) {}
}
