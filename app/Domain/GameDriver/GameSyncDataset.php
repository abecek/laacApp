<?php

declare(strict_types=1);

namespace App\Domain\GameDriver;

enum GameSyncDataset: string
{
    case Houses = 'houses';
    case Guilds = 'guilds';
    case GuildWars = 'guild_wars';
    case Characters = 'characters';
    case Online = 'online';
    case Deaths = 'deaths';
    case AccountBans = 'account_bans';
}
