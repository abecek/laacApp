<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\ConfigurationUrlParser;
use Throwable;

class ReadCacheRuntimeStatus
{
    public function __construct(
        private readonly Repository $config,
        private readonly Application $app,
    ) {}

    /** @return array{label: string, color: string} */
    public function read(): array
    {
        $storeName = $this->config->get('cache.default');
        $store = $this->config->get("cache.stores.{$storeName}");
        $driver = $store['driver'] ?? null;

        if (! is_string($driver) || $driver === '') {
            return ['label' => 'Cache: misconfigured', 'color' => 'danger'];
        }

        if ($driver !== 'redis') {
            return ['label' => 'Cache: '.ucfirst($driver), 'color' => 'gray'];
        }

        return $this->redisIsReachable($store['connection'] ?? 'default')
            ? ['label' => 'Cache: Redis (healthy)', 'color' => 'success']
            : ['label' => 'Cache: Redis (unavailable)', 'color' => 'danger'];
    }

    /**
     * Open a short-lived connection with the cache store's settings and issue a read-only ping.
     */
    private function redisIsReachable(mixed $name): bool
    {
        try {
            $config = $this->config->get('database.redis', []);
            if (! is_string($name) || ! isset($config[$name])) {
                return false;
            }

            $connection = (new ConfigurationUrlParser)->parseConfiguration($config[$name]);
            $config[$name] = array_replace($connection, [
                'timeout' => 0.75,
                'read_timeout' => 0.75,
                'read_write_timeout' => 0.75,
                'max_retries' => 0,
            ]);
            $config['options']['persistent'] = false;
            $redis = new RedisManager($this->app, $config['client'] ?? 'phpredis', $config);
            $response = $redis->resolve($name)->ping();

            return $response === true || (string) $response === 'PONG';
        } catch (Throwable) {
            return false;
        }
    }
}
