<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use PHPUnit\Framework\TestCase;

class SupportTicketDomainRulesTest extends TestCase
{
    public function test_only_active_thread_statuses_are_open_for_security_report_reuse(): void
    {
        $openStatuses = [
            SupportTicketStatus::Open,
            SupportTicketStatus::WaitingAdmin,
            SupportTicketStatus::WaitingUser,
        ];

        foreach (SupportTicketStatus::cases() as $status) {
            $this->assertSame(
                in_array($status, $openStatuses, true),
                $status->isOpen(),
                $status->value,
            );
        }
    }

    public function test_only_security_report_categories_allow_external_guest_thread_access(): void
    {
        $allowedCategories = [
            SupportTicketCategoryKey::RecoveryKeyChangeSecurity,
            SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity,
            SupportTicketCategoryKey::EmailChangeSecurity,
        ];

        foreach (SupportTicketCategoryKey::cases() as $category) {
            $this->assertSame(
                in_array($category, $allowedCategories, true),
                $category->allowsExternalGuestThreadAccess(),
                $category->value,
            );
        }
    }

    public function test_only_account_user_access_mode_is_visible_to_account_user(): void
    {
        $this->assertTrue(SupportTicketPublicAccessMode::AccountUser->isVisibleToAccountUser());
        $this->assertFalse(SupportTicketPublicAccessMode::ExternalSecurityReporter->isVisibleToAccountUser());
    }
}
