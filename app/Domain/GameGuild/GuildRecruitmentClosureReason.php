<?php

declare(strict_types=1);

namespace App\Domain\GameGuild;

enum GuildRecruitmentClosureReason: string
{
    case JoinedGuild = 'joined_guild';
    case AlreadyMember = 'already_member';
    case OwnershipChanged = 'ownership_changed';
    case CharacterDeletion = 'character_deletion';
    case GuildUnavailable = 'guild_unavailable';
}
