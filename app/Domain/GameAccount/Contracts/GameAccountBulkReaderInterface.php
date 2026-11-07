<?php

declare(strict_types=1);

namespace App\Domain\GameAccount\Contracts;

use App\Domain\GameAccount\GameAccountBatchData;
use App\Domain\GameAccount\GameAccountCursorData;

interface GameAccountBulkReaderInterface
{
    /**
     * Read one bounded page of engine accounts for operator-driven reconstruction import.
     *
     * Implementations must read through the read-only game connection, honour the requested limit,
     * order deterministically, and treat the cursor as opaque keyset continuation state. This is a
     * read contract: it must never write to the engine database.
     */
    public function readGameAccountBulkBatch(?GameAccountCursorData $cursor, int $limit): GameAccountBatchData;
}
