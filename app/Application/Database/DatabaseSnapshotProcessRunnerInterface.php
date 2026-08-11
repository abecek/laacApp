<?php

declare(strict_types=1);

namespace App\Application\Database;

interface DatabaseSnapshotProcessRunnerInterface
{
    /** Write one complete logical database dump to the already validated destination. */
    public function dump(DatabaseSnapshotConnection $connection, string $destination): void;

    /** Replace one configured database with the contents of a validated SQL snapshot. */
    public function restore(DatabaseSnapshotConnection $connection, string $source): void;
}
