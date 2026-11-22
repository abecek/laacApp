<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketStatus;
use Carbon\CarbonInterface;

final class SupportTicketLabels
{
    public static function category(SupportTicketCategoryKey $category): string
    {
        return match ($category) {
            SupportTicketCategoryKey::General => 'General support',
            SupportTicketCategoryKey::AccountAccess => 'Account access',
            SupportTicketCategoryKey::EmailVerification => 'Email verification',
            SupportTicketCategoryKey::PasswordSecurity => 'Password security',
            SupportTicketCategoryKey::RecoveryKeyChangeSecurity => 'Recovery key change security',
            SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity => 'Recovery key email change security',
            SupportTicketCategoryKey::EmailChangeSecurity => 'Email change security',
        };
    }

    public static function status(SupportTicketStatus $status): string
    {
        return match ($status) {
            SupportTicketStatus::Open => 'Open ticket',
            SupportTicketStatus::WaitingAdmin => 'Waiting Admin',
            SupportTicketStatus::WaitingUser => 'Waiting User',
            SupportTicketStatus::Resolved => 'Resolved ticket',
            SupportTicketStatus::Rejected => 'Rejected ticket',
            SupportTicketStatus::Duplicated => 'Duplicate ticket',
            SupportTicketStatus::Closed => 'Closed ticket',
        };
    }

    public static function relativeTime(?CarbonInterface $date, string $locale): ?string
    {
        return $date?->copy()->locale($locale === 'br' ? 'pt_BR' : $locale)->diffForHumans();
    }
}
