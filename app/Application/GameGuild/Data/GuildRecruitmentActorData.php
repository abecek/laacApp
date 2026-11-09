<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

use App\Models\GameDriver\GameCharacter;

/** A character identity paired with the individual source authority checked for this action. */
final readonly class GuildRecruitmentActorData
{
    public function __construct(
        public GameCharacter $character,
        public string $role,
    ) {}
}
