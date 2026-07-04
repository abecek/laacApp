<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Logging\Abstracts\DomainActivityLogger;
use App\Models\AdminUser;

class AdminActivityLogger extends DomainActivityLogger
{
    /**
     * Return the dedicated Laravel channel used for admin and back-office security events.
     */
    protected function channelName(): string
    {
        return 'admin';
    }

    /**
     * Return the required domain logger name used in admin.log prefixes.
     */
    protected function loggerName(): string
    {
        return 'ADMIN_LOGGER';
    }

    /**
     * Admin logs use explicit adminUserId context and must not inherit a public default guard identifier.
     */
    protected function authenticatedUserIdForPrefix(): int|string|null
    {
        return null;
    }

    /**
     * Record successful admin panel logins without storing credentials.
     */
    public function adminLoginSucceeded(AdminUser $adminUser, ?string $ipAddress): void
    {
        $this->info('admin_user.login_succeeded', [
            ...$this->adminUserContext($adminUser),
            'ipAddress' => $ipAddress,
        ]);
    }

    /**
     * Record admin access denials that are enforced by status or ACL checks.
     */
    public function adminAccessDenied(AdminUser $adminUser, string $reason, ?string $panelId = null): void
    {
        $this->info('admin_user.access_denied', [
            ...$this->adminUserContext($adminUser),
            'reason' => $reason,
            'panelId' => $panelId,
        ]);
    }

    /**
     * Keep admin context useful without including password, token, or 2FA material.
     *
     * @return array<string, mixed>
     */
    private function adminUserContext(AdminUser $adminUser): array
    {
        return [
            'adminUserId' => $adminUser->getKey(),
            'emailHash' => $this->hashIdentifier($adminUser->email),
            'nickname' => $adminUser->nickname,
            'status' => $adminUser->getRawOriginal('status'),
        ];
    }
}
