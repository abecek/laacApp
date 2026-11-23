<?php

declare(strict_types=1);

namespace App\Domain\GameHouse;

final class HouseRentPolicy
{
    /** An overdue bill can be paid manually while it is protected and no debit is outstanding. */
    public function isManualPaymentAllowed(
        string $state,
        ?int $protectedUntil,
        bool $hasPendingDebit,
        int $now,
    ): bool {
        return $state === 'overdue' && $protectedUntil !== null && $protectedUntil > $now && ! $hasPendingDebit;
    }

    /**
     * Select the disposition when both the retry budget and payment protection have run out.
     *
     * @return 'awaiting_repossession'|'review'|null
     */
    public function getExpiredBillState(
        int $failures,
        int $limit,
        ?int $protectedUntil,
        bool $isGuildHouse,
        int $now,
    ): ?string {
        if ($failures < $limit || $protectedUntil === null || $protectedUntil > $now) {
            return null;
        }

        return $isGuildHouse ? 'review' : 'awaiting_repossession';
    }
}
