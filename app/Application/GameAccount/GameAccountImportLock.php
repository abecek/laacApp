<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;

final readonly class GameAccountImportLock
{
    public function __construct(
        private CacheRepository $cache,
        private GameAccountReconstructionConfiguration $configuration,
    ) {}

    /**
     * Acquire an exclusive per-server import lock without blocking the caller.
     *
     * Two concurrent sweeps would race on the same unique key and would classify against each other's
     * half-written state, so a second run must fail fast instead of waiting.
     */
    public function acquire(string $serverKey): ?Lock
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            return null;
        }

        $lock = $store->lock(
            'game-account-import:'.$serverKey,
            $this->configuration->lockSeconds(),
        );

        return $lock->get() ? $lock : null;
    }
}
