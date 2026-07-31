<?php

declare(strict_types=1);

namespace App\Models;

use App\Application\Admin\AdminActivityLogger;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\AdminUserStatus;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivationToken;
use App\Models\Auth\AdminUserActivityEvent;
use Database\Factories\AdminUserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;

/**
 * Admin identity for future back-office authentication, separate from public users.
 */
class AdminUser extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasName
{
    /** @use HasFactory<AdminUserFactory> */
    use HasFactory, Notifiable;

    /**
     * Admin users are stored in the Laravel app database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nickname',
        'email',
        'email_verified_at',
        'password',
        'status',
        'two_factor_enabled_at',
        'two_factor_confirmed_at',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Allow only active admin identities with admin access ACL into the Filament admin panel.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() !== 'admin') {
            return $this->denyPanelAccess('wrong_panel', $panel);
        }

        if ($this->getRawOriginal('status') !== AdminUserStatus::Active->value) {
            return $this->denyPanelAccess('inactive_status', $panel);
        }

        if (! $this->hasAdminPermission(AdminPermissionKey::AdminAccess->value)) {
            return $this->denyPanelAccess('missing_admin_access_permission', $panel);
        }

        return true;
    }

    /**
     * Determine whether this admin has a role by its stable technical key.
     */
    public function hasAdminRole(string $roleKey): bool
    {
        return $this->roles()
            ->where('key', $roleKey)
            ->exists();
    }

    /**
     * Determine whether this admin has a permission through any assigned role.
     */
    public function hasAdminPermission(string $permissionKey): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->roles()
            ->whereHas(
                'permissions',
                fn ($permissionsQuery) => $permissionsQuery->where('key', $permissionKey),
            )
            ->exists();
    }

    /**
     * Super admins bypass granular permission checks but still need an active admin identity.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasAdminRole(AdminRoleKey::SuperAdmin->value);
    }

    /**
     * Let Filament display admin nicknames without requiring a public-style name column.
     */
    public function getFilamentName(): string
    {
        return $this->nickname;
    }

    /**
     * Return the decrypted TOTP secret consumed by Filament's authenticator-app provider.
     */
    public function getAppAuthenticationSecret(): ?string
    {
        return $this->two_factor_secret;
    }

    /**
     * Persist a TOTP secret through the model contract used by Filament's verification internals.
     */
    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->forceFill(['two_factor_secret' => $secret])->save();
    }

    /**
     * Use the admin email as the account label shown in authenticator applications.
     */
    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /**
     * Return bcrypt recovery-code hashes without ever exposing them through serialization.
     *
     * @return array<string>|null
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        $codes = $this->getAttribute('two_factor_recovery_codes');

        return is_array($codes) ? array_values($codes) : null;
    }

    /**
     * Atomically persist the remaining recovery-code hashes after successful consumption.
     *
     * @param  array<string>|null  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->forceFill(['two_factor_recovery_codes' => $codes])->save();
    }

    /**
     * Report whether this administrator has completed authenticator-app enrollment.
     */
    public function hasAppAuthentication(): bool
    {
        return filled($this->getAppAuthenticationSecret())
            && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Detect persisted MFA material without decrypting it so emergency reset survives loss of APP_KEY.
     */
    public function hasStoredAppAuthenticationMaterial(): bool
    {
        return filled($this->getRawOriginal('two_factor_secret'));
    }

    /**
     * Roles assigned to this admin identity.
     *
     * @return BelongsToMany<AdminRole, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AdminRole::class, 'admin_role_admin_user')
            ->withTimestamps();
    }

    /**
     * Link audit records where this admin identity performed the action.
     *
     * @return HasMany<AdminUserActivityEvent, $this>
     */
    public function activityEvents(): HasMany
    {
        return $this->hasMany(AdminUserActivityEvent::class, 'actor_admin_user_id');
    }

    /**
     * Resolve the newest successful admin login event for table and detail views.
     *
     * @return HasOne<AdminUserActivityEvent, $this>
     */
    public function latestLoginActivityEvent(): HasOne
    {
        return $this->hasOne(AdminUserActivityEvent::class, 'actor_admin_user_id')
            ->where('activity_type', AdminUserActivityType::LoginSucceeded->value)
            ->latestOfMany();
    }

    /**
     * One-time activation tokens issued for this admin identity.
     *
     * @return HasMany<AdminUserActivationToken, $this>
     */
    public function activationTokens(): HasMany
    {
        return $this->hasMany(AdminUserActivationToken::class);
    }

    /**
     * Cast status, session generation, and optional 2FA state into application-friendly types.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => AdminUserStatus::class,
            'auth_session_version' => 'integer',
            'two_factor_enabled_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
        ];
    }

    /**
     * Log panel access denials at the admin-security boundary while returning a Filament-friendly boolean.
     */
    private function denyPanelAccess(string $reason, Panel $panel): bool
    {
        app(AdminActivityLogger::class)->adminAccessDenied($this, $reason, $panel->getId());

        return false;
    }
}
