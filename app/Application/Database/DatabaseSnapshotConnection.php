<?php

declare(strict_types=1);

namespace App\Application\Database;

use SensitiveParameter;

/** Sanitized connection settings passed only to the local MariaDB client process. */
final readonly class DatabaseSnapshotConnection
{
    public function __construct(
        public string $name,
        public string $host,
        public int $port,
        public string $database,
        public string $username,
        #[SensitiveParameter]
        public string $password,
        public string $socket,
        public string $charset,
    ) {}
}
