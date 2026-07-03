<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Auth\AdminUserStatus;
use App\Models\Auth\AdminUserLoginEvent;
use Database\Factories\AdminUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Admin identity for future back-office authentication, separate from public users.
 */
class AdminUser extends Authenticatable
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
     * Link future mandatory admin-login audit records to this admin identity.
     *
     * @return HasMany<AdminUserLoginEvent, $this>
     */
    public function loginEvents(): HasMany
    {
        return $this->hasMany(AdminUserLoginEvent::class);
    }

    /**
     * Cast status and optional 2FA state into application-friendly types.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => AdminUserStatus::class,
            'two_factor_enabled_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_recovery_codes' => 'array',
        ];
    }
}
