<?php

declare(strict_types=1);

namespace App\Infrastructure\GameDatabase;

use App\Domain\GameDatabase\Contracts\GameDatabaseConnectionProbeInterface;
use App\Domain\GameDatabase\GameDatabaseFailureCategory;
use App\Domain\GameDatabase\GameDatabaseProbeResult;
use Illuminate\Database\DatabaseManager;
use Throwable;

class LaravelGameDatabaseConnectionProbe implements GameDatabaseConnectionProbeInterface
{
    public function __construct(private readonly DatabaseManager $databaseManager) {}

    /**
     * Open a fresh connection for every probe so a stale pooled PDO cannot produce a false success.
     */
    public function probe(string $connectionName): GameDatabaseProbeResult
    {
        $startedAt = hrtime(true);

        try {
            $this->databaseManager->purge($connectionName);
            $result = $this->databaseManager->connection($connectionName)->selectOne('SELECT 1 AS connection_test');
            $successful = is_object($result) && (int) ($result->connection_test ?? 0) === 1;

            return new GameDatabaseProbeResult(
                $successful,
                $this->elapsedMilliseconds($startedAt),
                $successful ? null : GameDatabaseFailureCategory::DatabaseQueryFailed,
            );
        } catch (Throwable $exception) {
            return new GameDatabaseProbeResult(
                false,
                $this->elapsedMilliseconds($startedAt),
                $this->classifyFailure($exception),
            );
        } finally {
            $this->databaseManager->disconnect($connectionName);
        }
    }

    /**
     * Map low-level driver text to a small safe category without returning the original DSN-bearing exception.
     */
    private function classifyFailure(Throwable $exception): GameDatabaseFailureCategory
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'access denied') || str_contains($message, 'authentication failed')) {
            return GameDatabaseFailureCategory::DatabaseAuthenticationFailed;
        }

        foreach (['connection refused', 'timed out', 'getaddrinfo', 'no such file', 'server has gone away'] as $part) {
            if (str_contains($message, $part)) {
                return GameDatabaseFailureCategory::DatabaseUnavailable;
            }
        }

        return GameDatabaseFailureCategory::DatabaseQueryFailed;
    }

    private function elapsedMilliseconds(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }
}
