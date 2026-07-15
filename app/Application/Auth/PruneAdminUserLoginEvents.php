<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Domain\Auth\AdminUserActivityType;
use App\Models\Auth\AdminUserActivityEvent;
use Illuminate\Support\Carbon;

final readonly class PruneAdminUserLoginEvents
{
    public function __construct(
        private AdminAuthConfiguration $authConfig,
    ) {}

    /**
     * Delete one bounded batch of admin login activity events older than configured retention.
     *
     * @return array{processed: int, deleted: int, cutoff: Carbon}
     */
    public function pruneBatch(): array
    {
        $cutoff = now()->subDays($this->authConfig->loginHistoryRetentionDays());

        $loginEventIds = AdminUserActivityEvent::query()
            ->where('activity_type', AdminUserActivityType::LoginSucceeded->value)
            ->where('created_at', '<', $cutoff)
            ->oldest('created_at')
            ->limit($this->authConfig->loginHistoryCleanupBatchSize())
            ->pluck('id');

        if ($loginEventIds->isEmpty()) {
            return [
                'processed' => 0,
                'deleted' => 0,
                'cutoff' => $cutoff,
            ];
        }

        $deleted = AdminUserActivityEvent::query()
            ->whereKey($loginEventIds->all())
            ->delete();

        return [
            'processed' => $loginEventIds->count(),
            'deleted' => $deleted,
            'cutoff' => $cutoff,
        ];
    }
}
