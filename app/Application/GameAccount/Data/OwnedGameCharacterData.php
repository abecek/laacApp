<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

/** Private dashboard summary; no engine IDs or source metadata. */
final readonly class OwnedGameCharacterData
{
    public function __construct(
        public string $name,
        public int $level,
        public ?string $vocationName,
        public bool $hasPublicProfile,
    ) {}
}
