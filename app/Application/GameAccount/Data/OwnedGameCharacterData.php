<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

use Carbon\CarbonImmutable;

/**
 * Flat, immutable dashboard row projection, including optional presentation-only guild links.
 *
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
 * @SuppressWarnings("PHPMD.ExcessiveParameterList")
 */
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
        public ?string $guildName = null,
        public ?string $guildUrl = null,
        public ?int $guildId = null,
        public bool $isGuildLeader = false,
        public bool $canLeaveGuild = false,
    ) {}
}
