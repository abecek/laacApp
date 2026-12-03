<?php

declare(strict_types=1);

namespace App\Domain\ItemShop;

/** Status confirmed by a payment provider, before LAAC applies the wallet outcome. */
enum GatewayPaymentStatus
{
    case Pending;
    case Expired;
    case Paid;
}
