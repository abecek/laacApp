<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportTicketCategoryKey: string
{
    case General = 'general';
    case AccountAccess = 'account_access';
    case EmailVerification = 'email_verification';
    case PasswordSecurity = 'password_security';
    case RecoveryKeyChangeSecurity = 'recovery_key_change_security';
    case RecoveryKeyEmailChangeSecurity = 'recovery_key_email_change_security';
    case EmailChangeSecurity = 'email_change_security';

    /**
     * Allow mailbox-token holders to view account-linked security tickets without trusting an account session.
     */
    public function allowsExternalGuestThreadAccess(): bool
    {
        return in_array($this, [
            self::RecoveryKeyChangeSecurity,
            self::RecoveryKeyEmailChangeSecurity,
            self::EmailChangeSecurity,
        ], true);
    }
}
