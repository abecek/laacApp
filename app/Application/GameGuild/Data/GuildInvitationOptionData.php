<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

final readonly class GuildInvitationOptionData
{
    public function __construct(
        public int $guildId,
        public string $guildName,
        public int $characterId,
        public string $characterName,
    ) {}
}
