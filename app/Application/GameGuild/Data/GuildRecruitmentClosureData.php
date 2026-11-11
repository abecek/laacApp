<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

use App\Domain\GameGuild\GuildRecruitmentClosureReason;

final readonly class GuildRecruitmentClosureData
{
    public function __construct(
        public GuildRecruitmentClosureReason $reason,
        public ?int $guildId = null,
        public ?string $guildName = null,
    ) {}
}
