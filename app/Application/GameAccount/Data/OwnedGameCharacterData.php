<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

use Carbon\CarbonImmutable;

/** Private dashboard summary; no engine IDs or source metadata. */
/** @SuppressWarnings("PHPMD.BooleanArgumentFlag") */
final readonly class OwnedGameCharacterData
{
    public function __construct(
        public string $name,
        public int $level,
        public ?string $vocationName,
        public bool $hasPublicProfile,
        public int $localId = 0,
        public bool $deletionPending = false,
        public ?CarbonImmutable $deletionDueAt = null,
        public ?string $deletionState = null,
    ) {}
}
