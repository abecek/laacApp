<?php

declare(strict_types=1);

namespace App\Domain\ItemShop;

enum PointPaymentState: string
{
    case Pending = 'pending';
    case Expired = 'expired';
    case Credited = 'credited';
    case Refunded = 'refunded';
    case Disputed = 'disputed';
    case Review = 'review';
}
