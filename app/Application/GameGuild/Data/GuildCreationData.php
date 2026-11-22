<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

final readonly class GuildCreationData
{
    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") Runtime previews may admit online founders. */
    public function __construct(
        public string $accountId,
        public string $characterId,
        public string $name,
        public int $createdAt,
        public int $minimumLevel,
        public bool $premiumRequired,
        public int $minimumAgeDays,
        public int $maximumLed,
        public bool $allowOnlinePreview = false,
    ) {}
}
