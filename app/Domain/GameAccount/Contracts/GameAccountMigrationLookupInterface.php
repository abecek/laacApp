<?php

declare(strict_types=1);

namespace App\Domain\GameAccount\Contracts;

use App\Domain\GameAccount\GameAccountLinkSelector;
use App\Domain\GameAccount\GameAccountRecordData;

interface GameAccountMigrationLookupInterface
{
    /**
     * Read at most two matches so migration can distinguish unique results from ambiguous identities.
     *
     * @return list<GameAccountRecordData>
     */
    public function findGameAccountsForMigration(GameAccountLinkSelector $selector, string $value): array;
}
