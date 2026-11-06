<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Domain\GameDriver\Contracts\GameServerStatusProbeInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use InvalidArgumentException;

final readonly class GameServerStatus
{
    private const int CACHE_SECONDS = 180;

    public function __construct(
        private Config $config,
        private Cache $cache,
        private GameServerStatusProbeInterface $probe,
    ) {}

    /** An empty host disables monitoring and keeps the link neutral. */
    public function configured(): bool
    {
        return $this->host() !== '';
    }

    /**
     * Read only cached status; never connect to TFS during a public request.
     */
    public function cached(): ?bool
    {
        if (! $this->configured()) {
            return null;
        }

        try {
            $port = $this->port();
        } catch (InvalidArgumentException) {
            return null;
        }

        $status = $this->cache->get($this->cacheKey($port));

        return is_bool($status) ? $status : null;
    }

    /**
     * Probe the operator's endpoint and publish a short-lived observation independently of online membership.
     *
     * @throws InvalidArgumentException If the configured endpoint is invalid.
     */
    public function refresh(): ?bool
    {
        if (! $this->configured()) {
            return null;
        }

        $host = $this->host();
        $port = $this->port();
        $responds = $this->probe->responds($host, $port);
        $this->cache->put($this->cacheKey($port), $responds, self::CACHE_SECONDS);

        return $responds;
    }

    /** Normalize an operator-provided hostname or IP. */
    private function host(): string
    {
        $host = $this->config->get('game-server-status.host', '');

        return is_string($host) ? trim($host) : '';
    }

    /**
     * Validate the endpoint before it can be used as a socket address or cache key.
     *
     * @throws InvalidArgumentException If the host or port is invalid.
     */
    private function port(): int
    {
        $host = $this->host();
        $port = filter_var($this->config->get('game-server-status.port', 7171), FILTER_VALIDATE_INT);
        if (filter_var($host, FILTER_VALIDATE_IP) === false
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw new InvalidArgumentException('The game status host must be a hostname or IP address.');
        }
        if (! is_int($port) || $port < 1 || $port > 65535) {
            throw new InvalidArgumentException('The game status port must be between 1 and 65535.');
        }

        return $port;
    }

    /** Do not reuse a status after an endpoint change. */
    private function cacheKey(int $port): string
    {
        return 'game:server-status:'.hash('sha256', $this->host().':'.$port);
    }
}
