<?php

declare(strict_types=1);

namespace App\Application\GameDatabase;

use App\Domain\GameDatabase\GameDatabaseTransport;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

class GameDatabaseConnectionConfiguration
{
    public function __construct(private readonly Repository $config) {}

    /**
     * Resolve the selected transport and reject unknown values without silently falling back to direct access.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function transport(): GameDatabaseTransport
    {
        $transport = $this->string('game-database.transport');

        return GameDatabaseTransport::tryFrom($transport)
            ?? throw new InvalidArgumentException('GAME_DB_TRANSPORT must be direct or ssh_tunnel.');
    }

    public function connectionName(): string
    {
        return $this->string('game-database.connection_name');
    }

    public function tunnelEndpointHost(): string
    {
        return $this->string('game-database.ssh.local_host');
    }

    public function tunnelEndpointPort(): int
    {
        return $this->integer('game-database.ssh.local_port', 1, 65535);
    }

    public function connectTimeoutSeconds(): int
    {
        return $this->integer('game-database.ssh.connect_timeout_seconds', 1, 60);
    }

    public function diagnosticMaximumAttempts(): int
    {
        return $this->integer('game-database.diagnostics.maximum_attempts', 1, 20);
    }

    public function diagnosticDecaySeconds(): int
    {
        return $this->integer('game-database.diagnostics.decay_seconds', 1, 300);
    }

    /**
     * Validate only the selected transport so an unused SSH configuration never blocks direct installations.
     */
    public function ensureIsValid(): void
    {
        $transport = $this->transport();
        $this->requiredString('game-database.connection_name', 'Game database connection name');
        $this->requiredString('game-database.target.database', 'Game database name');
        $this->requiredString('game-database.target.username', 'Game database username');
        $this->integer('game-database.target.port', 1, 65535);

        if ($transport === GameDatabaseTransport::Direct) {
            if ($this->string('game-database.target.socket') === '') {
                $this->requiredString('game-database.target.host', 'Game database host');
            }

            return;
        }

        $this->requiredString('game-database.target.host', 'Game database host');
        $this->requiredString('game-database.ssh.host', 'SSH host');
        $this->integer('game-database.ssh.port', 1, 65535);
        $this->requiredString('game-database.ssh.user', 'SSH user');
        $this->requiredString('game-database.ssh.private_key_file', 'SSH private-key file');
        $this->requiredString('game-database.ssh.known_hosts_file', 'SSH known-hosts file');
        $this->requiredString('game-database.ssh.local_host', 'SSH local-forward host');
        $this->tunnelEndpointPort();
        $this->connectTimeoutSeconds();
        $this->integer('game-database.ssh.server_alive_interval_seconds', 1, 300);
        $this->integer('game-database.ssh.server_alive_count_max', 1, 20);
    }

    /**
     * Read a trimmed scalar configuration value without accepting arrays or objects as credentials metadata.
     */
    private function string(string $key): string
    {
        $value = $this->config->get($key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function requiredString(string $key, string $label): string
    {
        $value = $this->string($key);

        if ($value === '') {
            throw new InvalidArgumentException("{$label} must be configured.");
        }

        return $value;
    }

    /**
     * Reject ambiguous or unsafe integer coercions before they reach socket and timeout APIs.
     */
    private function integer(string $key, int $minimum, int $maximum): int
    {
        $value = filter_var($this->config->get($key), FILTER_VALIDATE_INT);

        if (! is_int($value) || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException("Configuration [{$key}] must be between {$minimum} and {$maximum}.");
        }

        return $value;
    }
}
