<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

final readonly class PointCheckoutQuote
{
    /** Price, gateway and environment explicitly accepted by the buyer. */
    public function __construct(
        public string $key,
        public string $gateway,
        public string $mode,
        public int $amount,
        public int $points,
        public string $currency,
    ) {}
}
