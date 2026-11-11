<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

final readonly class GuildRecruitmentRequirementsData
{
    public function __construct(
        public string $characterId,
        public string $accountId,
        public int $minimumLevel,
        public bool $premiumRequired,
    ) {}
}
