<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Technical admin role used by the custom admin ACL foundation.
 */
class AdminRole extends Model
{
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'name',
        'description',
    ];

    /**
     * Admin users assigned to this technical role.
     *
     * @return BelongsToMany<AdminUser, $this>
     */
    public function adminUsers(): BelongsToMany
    {
        return $this->belongsToMany(AdminUser::class, 'admin_role_admin_user')
            ->withTimestamps();
    }

    /**
     * Permissions granted to admins through this role.
     *
     * @return BelongsToMany<AdminPermission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(AdminPermission::class, 'admin_permission_admin_role')
            ->withTimestamps();
    }
}
