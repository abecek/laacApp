<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminUserActivationToken extends Model
{
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'admin_user_id',
        'admin_role_id',
        'token_hash',
        'expires_at',
        'used_at',
        'revoked_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'token_hash',
    ];

    /**
     * Admin identity this one-time activation token can activate.
     *
     * @return BelongsTo<AdminUser, $this>
     */
    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }

    /**
     * Planned role to assign after successful activation.
     *
     * @return BelongsTo<AdminRole, $this>
     */
    public function adminRole(): BelongsTo
    {
        return $this->belongsTo(AdminRole::class);
    }

    /**
     * Cast activation lifecycle timestamps for expiry, revocation, and one-time usage checks.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
