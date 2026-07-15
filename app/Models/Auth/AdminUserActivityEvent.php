<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use Database\Factories\Auth\AdminUserActivityEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Immutable admin-panel activity audit record with a clear actor and optional target.
 *
 * @property int $id
 * @property int|null $actor_admin_user_id
 * @property AdminUserActivityType $activity_type
 * @property string|null $target_type
 * @property int|null $target_id
 * @property array<string, mixed>|null $context
 * @property string|null $ip_address_hash
 * @property string|null $user_agent_hash
 * @property Carbon|null $created_at
 */
class AdminUserActivityEvent extends Model
{
    /** @use HasFactory<AdminUserActivityEventFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $connection = 'app';

    protected $table = 'admin_user_activity_events';

    /**
     * Prevent direct mass assignment of context; use RecordAdminUserActivity for sanitized writes.
     *
     * @var list<string>
     */
    protected $guarded = [
        'id',
        'context',
    ];

    /**
     * Link this audit event to the admin identity that performed the action, when known.
     *
     * @return BelongsTo<AdminUser, $this>
     */
    public function actorAdminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'actor_admin_user_id');
    }

    /**
     * Cast activity metadata into application-friendly immutable values.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activity_type' => AdminUserActivityType::class,
            'context' => 'array',
        ];
    }
}
