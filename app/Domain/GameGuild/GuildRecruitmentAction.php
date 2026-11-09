<?php

declare(strict_types=1);

namespace App\Domain\GameGuild;

/** Separate permitted sender roles from officer-only guild-side cancellation. */
enum GuildRecruitmentAction
{
    case Invite;
    case Cancel;
}
