<?php

declare(strict_types=1);

namespace App\Domain\Account;

enum RecoveryKeyChangeStatus: string
{
    case Pending = 'pending';
    case Activated = 'activated';
    case Cancelled = 'cancelled';
}
