<?php

declare(strict_types=1);

namespace App\Domain\Auth;

enum PublicTwoFactorResetStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
