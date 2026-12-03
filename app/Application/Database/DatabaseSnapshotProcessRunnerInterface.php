<?php

declare(strict_types=1);

namespace App\Application\Database;

interface DatabaseSnapshotProcessRunnerInterface
{
    /**
     * Omit both schema and rows for the excluded tables so restore preserves their destination values.
     *
     * @param  list<string>  $excludedTables  Unqualified table names on this connection.
     */
    public function dump(DatabaseSnapshotConnection $connection, string $destination, array $excludedTables = []): void;

    /** Replace one configured database with the contents of a validated SQL snapshot. */
    public function restore(DatabaseSnapshotConnection $connection, string $source): void;
}
