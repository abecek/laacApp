<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Logging\Abstracts\DomainActivityLogger;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\User;

/**
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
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
     * Record admin identity creation without storing credentials or raw email addresses.
     */
    public function adminUserCreated(AdminUser $actor, AdminUser $target): void
    {
        $this->info('admin_user.created', [
            'actor' => $this->adminUserContext($actor),
            'target' => $this->adminUserContext($target),
        ]);
    }

    /**
     * Record safe admin identity updates.
     *
     * @param  array<string>  $changedFields
     */
    public function adminUserUpdated(AdminUser $actor, AdminUser $target, array $changedFields): void
    {
        $this->info('admin_user.updated', [
            'actor' => $this->adminUserContext($actor),
            'target' => $this->adminUserContext($target),
            'changedFields' => $changedFields,
        ]);
    }

    /**
     * Record admin role assignment changes by role key.
     *
     * @param  array<string>  $roleKeys
     */
    public function adminUserRolesUpdated(AdminUser $actor, AdminUser $target, array $roleKeys): void
    {
        $this->info('admin_user.roles_updated', [
            'actor' => $this->adminUserContext($actor),
            'target' => $this->adminUserContext($target),
            'roleKeys' => $roleKeys,
        ]);
    }

    /**
     * Record admin activation email delivery for a newly invited admin.
     */
    public function adminActivationEmailSent(AdminUser $actor, AdminUser $target, AdminRole $role): void
    {
        $this->info('admin_user.activation_email_sent', [
            'actor' => $this->adminUserContext($actor),
            'target' => $this->adminUserContext($target),
            'role' => $this->adminRoleContext($role),
        ]);
    }

    /**
     * Record admin activation email resend requests.
     */
    public function adminActivationEmailResent(AdminUser $actor, AdminUser $target, AdminRole $role): void
    {
        $this->info('admin_user.activation_email_resent', [
            'actor' => $this->adminUserContext($actor),
            'target' => $this->adminUserContext($target),
            'role' => $this->adminRoleContext($role),
        ]);
    }

    /**
     * Record a successful admin invitation activation.
     */
    public function adminActivated(AdminUser $adminUser): void
    {
        $this->info('admin_user.activated', [
            ...$this->adminUserContext($adminUser),
        ]);
    }

    /**
     * Record failed admin activation attempts without logging raw token material.
     */
    public function adminActivationFailed(AdminUser $adminUser, string $reason): void
    {
        $this->info('admin_user.activation_failed', [
            ...$this->adminUserContext($adminUser),
            'reason' => $reason,
        ]);
    }

    /**
     * Record self-service admin MFA enablement or disablement without logging factor material.
     */
    public function adminTwoFactorStateChanged(AdminUser $adminUser, string $state): void
    {
        $this->info('admin_user.two_factor_state_changed', [
            ...$this->adminUserContext($adminUser),
            'state' => $state,
        ]);
    }

    /**
     * Record recovery-code regeneration without logging codes or hashes.
     */
    public function adminTwoFactorRecoveryCodesRegenerated(AdminUser $adminUser): void
    {
        $this->info('admin_user.two_factor_recovery_codes_regenerated', [
            ...$this->adminUserContext($adminUser),
        ]);
    }

    /**
     * Record successful use of a single-use recovery code without logging the code or its hash.
     */
    public function adminTwoFactorRecoveryCodeUsed(AdminUser $adminUser): void
    {
        $this->info('admin_user.two_factor_recovery_code_used', [
            ...$this->adminUserContext($adminUser),
        ]);
    }

    /**
     * Record a server-side emergency MFA reset without logging factor material.
     */
    public function adminTwoFactorEmergencyReset(AdminUser $adminUser): void
    {
        $this->info('admin_user.two_factor_emergency_reset', [
            ...$this->adminUserContext($adminUser),
            'source' => 'cli',
        ]);
    }

    public function publicUserTwoFactorReset(AdminUser $actor, User $target): void
    {
        $this->info('public_user.two_factor_reset', [
            'actor' => $this->adminUserContext($actor),
            'targetPublicUserId' => $target->getKey(),
        ]);
    }

    /**
     * Record admin ACL role creation.
     */
    public function adminRoleCreated(AdminUser $actor, AdminRole $role): void
    {
        $this->info('admin_role.created', [
            'actor' => $this->adminUserContext($actor),
            'role' => $this->adminRoleContext($role),
        ]);
    }

    /**
     * Record safe admin ACL role metadata updates.
     *
     * @param  array<string>  $changedFields
     */
    public function adminRoleUpdated(AdminUser $actor, AdminRole $role, array $changedFields): void
    {
        $this->info('admin_role.updated', [
            'actor' => $this->adminUserContext($actor),
            'role' => $this->adminRoleContext($role),
            'changedFields' => $changedFields,
        ]);
    }

    /**
     * Record admin ACL role permission changes by permission key.
     *
     * @param  array<string>  $permissionKeys
     */
    public function adminRolePermissionsUpdated(AdminUser $actor, AdminRole $role, array $permissionKeys): void
    {
        $this->info('admin_role.permissions_updated', [
            'actor' => $this->adminUserContext($actor),
            'role' => $this->adminRoleContext($role),
            'permissionKeys' => $permissionKeys,
        ]);
    }

    /**
     * Record admin ACL role deletion.
     */
    public function adminRoleDeleted(AdminUser $actor, AdminRole $role): void
    {
        $this->info('admin_role.deleted', [
            'actor' => $this->adminUserContext($actor),
            'role' => $this->adminRoleContext($role),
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

    /**
     * Keep admin role context stable and free from unrelated model payloads.
     *
     * @return array<string, mixed>
     */
    private function adminRoleContext(AdminRole $role): array
    {
        return [
            'adminRoleId' => $role->getKey(),
            'key' => $role->key,
            'name' => $role->name,
        ];
    }
}
