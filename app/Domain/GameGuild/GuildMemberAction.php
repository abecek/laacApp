<?php

declare(strict_types=1);

namespace App\Domain\GameGuild;

enum GuildMemberAction: string
{
    case Leave = 'leave';
    case Kick = 'kick';
    case Promote = 'promote';
    case Demote = 'demote';

    public function operation(): string
    {
        return match ($this) {
            self::Leave => 'guild.leave.v1', self::Kick => 'guild.kick.v1',
            self::Promote, self::Demote => 'guild.rank.change.v1',
        };
    }
}
