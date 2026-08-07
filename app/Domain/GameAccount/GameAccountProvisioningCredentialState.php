<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

enum GameAccountProvisioningCredentialState: string
{
    case Active = 'active';
    case PendingEmailVerification = 'pending_email_verification';
}
