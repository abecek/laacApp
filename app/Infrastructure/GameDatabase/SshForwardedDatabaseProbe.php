<?php

declare(strict_types=1);

namespace App\Infrastructure\GameDatabase;

use App\Domain\GameDatabase\Contracts\GameDatabaseTunnelProbeInterface;
use App\Domain\GameDatabase\GameDatabaseFailureCategory;
use App\Domain\GameDatabase\GameDatabaseProbeResult;

class SshForwardedDatabaseProbe implements GameDatabaseTunnelProbeInterface
{
    /**
     * Require a byte from the remote database greeting so a locally bound but broken forward cannot pass.
     */
    public function probe(string $host, int $port, int $timeoutSeconds): GameDatabaseProbeResult
    {
        $startedAt = hrtime(true);
        $errorCode = 0;
        $errorMessage = '';

        set_error_handler(static fn (): bool => true);

        try {
            $socket = stream_socket_client(
                "tcp://{$host}:{$port}",
                $errorCode,
                $errorMessage,
                $timeoutSeconds,
                STREAM_CLIENT_CONNECT,
            );
        } finally {
            restore_error_handler();
        }

        if (! is_resource($socket) || ($errorCode !== 0 && $errorMessage !== '')) {
            return new GameDatabaseProbeResult(
                false,
                $this->elapsedMilliseconds($startedAt),
                GameDatabaseFailureCategory::TunnelUnavailable,
            );
        }

        try {
            stream_set_timeout($socket, $timeoutSeconds);
            $greeting = fread($socket, 1);

            if ($greeting === false || $greeting === '') {
                return new GameDatabaseProbeResult(
                    false,
                    $this->elapsedMilliseconds($startedAt),
                    GameDatabaseFailureCategory::TunnelTargetUnavailable,
                );
            }

            return new GameDatabaseProbeResult(true, $this->elapsedMilliseconds($startedAt));
        } finally {
            fclose($socket);
        }
    }

    private function elapsedMilliseconds(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }
}
