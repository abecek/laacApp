<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use App\Application\Database\DatabaseSnapshotConnection;
use App\Application\Database\DatabaseSnapshotProcessRunnerInterface;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Execute MariaDB logical backup tools without placing passwords in command arguments or snapshot metadata. */
final class MariaDbSnapshotProcessRunner implements DatabaseSnapshotProcessRunnerInterface
{
    public function dump(DatabaseSnapshotConnection $connection, string $destination, array $excludedTables = []): void
    {
        $output = fopen($destination, 'wb');

        if ($output === false) {
            throw new RuntimeException('Unable to create the database snapshot file.');
        }

        try {
            $process = $this->process('mariadb-dump', $connection, [
                '--single-transaction',
                '--quick',
                '--skip-lock-tables',
                '--hex-blob',
                '--add-drop-table',
                '--skip-comments',
                '--default-character-set='.$connection->charset,
                ...array_map(
                    static fn (string $table): string => '--ignore-table='.$connection->database.'.'.$table,
                    $excludedTables,
                ),
                $connection->database,
            ]);
            $process->run(static function (string $type, string $buffer) use ($output): void {
                if ($type === Process::OUT) {
                    fwrite($output, $buffer);
                }
            });
        } finally {
            fclose($output);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException($this->failureMessage('export', $connection));
        }
    }

    public function restore(DatabaseSnapshotConnection $connection, string $source): void
    {
        $input = fopen($source, 'rb');

        if ($input === false) {
            throw new RuntimeException('Unable to read the database snapshot file.');
        }

        try {
            $process = $this->process('mariadb', $connection, [
                '--default-character-set='.$connection->charset,
                '--database='.$connection->database,
            ]);
            $process->setInput($input);
            $process->run();
        } finally {
            fclose($input);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException($this->failureMessage('import', $connection));
        }
    }

    /** Build a non-shell process whose environment carries the password outside the visible command line. */
    private function process(
        string $executable,
        DatabaseSnapshotConnection $connection,
        array $arguments,
    ): Process {
        $endpoint = $connection->socket !== ''
            ? ['--socket='.$connection->socket]
            : ['--host='.$connection->host, '--port='.(string) $connection->port];
        $process = new Process([
            $executable,
            '--user='.$connection->username,
            ...$endpoint,
            ...$arguments,
        ], base_path(), ['MYSQL_PWD' => $connection->password]);
        $process->setTimeout(null);

        return $process;
    }

    private function failureMessage(string $operation, DatabaseSnapshotConnection $connection): string
    {
        $hint = $connection->name === 'game'
            ? ' Check the tunnel and connection with [bin/artisan game-db:status].'
            : '';

        return "Database snapshot {$operation} failed for [{$connection->name}].{$hint}";
    }
}
