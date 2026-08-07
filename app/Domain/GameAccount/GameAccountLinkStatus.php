<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

enum GameAccountLinkStatus: string
{
    case Pending = 'pending';
    case PendingEmailVerification = 'pending_email_verification';
    case Active = 'active';
    case ReconciliationRequired = 'reconciliation_required';
    case Disabled = 'disabled';
}
