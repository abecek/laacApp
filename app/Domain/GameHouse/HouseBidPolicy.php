<?php

declare(strict_types=1);

namespace App\Domain\GameHouse;

use InvalidArgumentException;

final readonly class HouseBidPolicy
{
    /** @throws InvalidArgumentException If terms are invalid or the next bid exceeds native signed-int64 gold. */
    public function calculateMinimumBid(int $basePrice, ?int $highestBid, int $increment): int
    {
        if ($basePrice < 0 || $increment < 1 || ($highestBid !== null && $highestBid < 1)) {
            throw new InvalidArgumentException('Invalid house bid terms.');
        }
        if ($highestBid === null) {
            return max(1, $basePrice);
        }
        if ($highestBid > PHP_INT_MAX - $increment) {
            throw new InvalidArgumentException('The next house bid exceeds the supported gold amount.');
        }

        return max($basePrice, $highestBid + $increment);
    }

    /** @throws InvalidArgumentException If an own-bid increase does not exceed the already held amount. */
    public function calculateAdditionalReservation(int $bid, int $alreadyHeld): int
    {
        if ($alreadyHeld < 0 || $bid <= $alreadyHeld) {
            throw new InvalidArgumentException('The bid must exceed the already reserved amount.');
        }

        return $bid - $alreadyHeld;
    }

    /** A near-deadline bid extends by one window, up to the frozen cap; expired auctions never reopen. */
    public function calculateDeadline(int $deadline, int $now, int $windowSeconds, int $maximumDeadline): int
    {
        if ($now >= $deadline || $windowSeconds <= 0 || $deadline - $now > $windowSeconds) {
            return $deadline;
        }

        return $deadline + min($windowSeconds, max(0, $maximumDeadline - $deadline));
    }
}
