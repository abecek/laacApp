<?php

declare(strict_types=1);

namespace App\Domain\Account;

enum EmailChangeRequestStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
