<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Models\Auth\UserLoginEvent;
use Illuminate\Support\Carbon;

final readonly class PrunePublicUserLoginEvents
{
    public function __construct(
        private PublicAuthConfiguration $authConfig,
    ) {}

    /**
     * Delete one bounded batch of public login events older than configured retention.
     *
     * @return array{processed: int, deleted: int, cutoff: Carbon}
     */
    public function pruneBatch(): array
    {
        $cutoff = now()->subDays($this->authConfig->publicLoginHistoryRetentionDays());

        $loginEventIds = UserLoginEvent::query()
            ->where('logged_in_at', '<', $cutoff)
            ->oldest('logged_in_at')
            ->limit($this->authConfig->publicLoginHistoryCleanupBatchSize())
            ->pluck('id');

        if ($loginEventIds->isEmpty()) {
            return [
                'processed' => 0,
                'deleted' => 0,
                'cutoff' => $cutoff,
            ];
        }

        $deleted = UserLoginEvent::query()
            ->whereKey($loginEventIds->all())
            ->delete();

        return [
            'processed' => $loginEventIds->count(),
            'deleted' => $deleted,
            'cutoff' => $cutoff,
        ];
    }
}
