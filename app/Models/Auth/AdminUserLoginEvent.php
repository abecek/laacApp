<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Models\AdminUser;
use Database\Factories\Auth\AdminUserLoginEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admin login audit record for future mandatory back-office security history.
 */
class AdminUserLoginEvent extends Model
{
    /** @use HasFactory<AdminUserLoginEventFactory> */
    use HasFactory;

    protected $connection = 'app';

    protected $table = 'admin_users_login_events';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'admin_user_id',
        'ip_address',
        'user_agent',
        'logged_in_at',
    ];

    /**
     * Link this audit record to the admin identity that logged in.
     *
     * @return BelongsTo<AdminUser, $this>
     */
    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }

    /**
     * Preserve login timestamps as immutable audit dates in application code.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'logged_in_at' => 'datetime',
        ];
    }
}
