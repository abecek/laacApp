<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments\Stripe;

interface StripeCheckoutReadProbe
{
    /** Check read access without opening a Checkout Session. */
    public function canReadCheckoutSessions(string $mode): bool;
}
