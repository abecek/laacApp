<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Domain\GameDriver\GameSyncDataset;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;

final readonly class GameSyncLock
{
    public function __construct(
        private CacheRepository $cache,
        private GameDriverConfiguration $configuration,
    ) {}

    /** Acquire a cross-process dataset lock without blocking an HTTP or scheduler worker. */
    public function acquire(GameSyncDataset $dataset): ?Lock
    {
        $key = implode(':', [
            'game-sync',
            $this->configuration->serverKey(),
            $dataset->value,
        ]);
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            return null;
        }

        $lock = $store->lock($key, $this->configuration->lockSeconds());

        return $lock->get() ? $lock : null;
    }
}
