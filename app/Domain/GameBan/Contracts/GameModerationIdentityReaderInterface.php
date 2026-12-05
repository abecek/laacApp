<?php

declare(strict_types=1);

namespace App\Domain\GameBan\Contracts;

use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanSourceFailureException;

interface GameModerationIdentityReaderInterface
{
    /**
     * Read the exact engine identity without credentials.
     *
     * @throws GameBanSourceFailureException If the authoritative identity cannot be read.
     */
    public function readBanIdentity(string $accountId): ?GameBanIdentity;
}
