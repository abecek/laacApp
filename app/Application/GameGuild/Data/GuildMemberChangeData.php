<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuildMembership;

final readonly class GuildMemberChangeData
{
    public function __construct(
        public GameCharacter $actor,
        public GameCharacter $target,
        public GameGuildMembership $membership,
    ) {}
}
