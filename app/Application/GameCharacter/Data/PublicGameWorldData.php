<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Data;

/** Public, non-secret identity of one logical game world. */
final readonly class PublicGameWorldData
{
    public function __construct(
        public string $key,
        public string $name,
        public string $serverKey,
    ) {}
}
