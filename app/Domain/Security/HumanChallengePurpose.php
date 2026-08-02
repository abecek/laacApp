<?php

declare(strict_types=1);

namespace App\Domain\Security;

enum HumanChallengePurpose: string
{
    case AdminLogin = 'admin-login';
    case Login = 'login';
    case Registration = 'registration';
    case PasswordResetRequest = 'password-reset-request';
    case EmailVerificationResend = 'email-verification-resend';
    case EmailChangeRequest = 'email-change-request';
    case RecoveryKeyEmailChange = 'recovery-key-email-change';
    case TwoFactorRecovery = 'two-factor-recovery';
    case SupportTicketCreateGuest = 'support-ticket-create-guest';
    case SupportTicketCreateAccount = 'support-ticket-create-account';
    case SupportTicketReplyGuest = 'support-ticket-reply-guest';
    case SupportTicketReplyAccount = 'support-ticket-reply-account';
}
