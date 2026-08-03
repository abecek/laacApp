<?php

declare(strict_types=1);

namespace App\Domain\GameDatabase;

enum GameDatabaseTransport: string
{
    case Direct = 'direct';
    case SshTunnel = 'ssh_tunnel';
}
