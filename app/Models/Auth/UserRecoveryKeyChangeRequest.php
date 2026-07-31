<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $new_recovery_key_hash
 * @property string|null $new_recovery_key_lookup_key_id
 * @property string|null $new_recovery_key_lookup_digest
 * @property string $status
 * @property string|null $report_token_hash
 * @property string|null $report_token_encrypted
 * @property Carbon $requested_at
 * @property Carbon $activates_at
 * @property Carbon|null $activated_at
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by_admin_user_id
 * @property int|null $cancellation_support_ticket_id
 */
class UserRecoveryKeyChangeRequest extends Model
{
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'new_recovery_key_hash',
        'new_recovery_key_lookup_key_id',
        'new_recovery_key_lookup_digest',
        'status',
        'report_token_hash',
        'report_token_encrypted',
        'requested_at',
        'activates_at',
        'activated_at',
        'cancelled_at',
        'cancelled_by_admin_user_id',
        'cancellation_support_ticket_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'new_recovery_key_hash',
        'new_recovery_key_lookup_key_id',
        'new_recovery_key_lookup_digest',
        'report_token_hash',
        'report_token_encrypted',
    ];

    /**
     * Link the delayed recovery-key rotation to the public user who requested it.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Link the admin who stopped the delayed rotation after support review.
     *
     * @return BelongsTo<AdminUser, $this>
     */
    public function cancelledByAdminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'cancelled_by_admin_user_id');
    }

    /**
     * Link the support ticket that justified stopping the delayed rotation.
     *
     * @return BelongsTo<SupportTicket, $this>
     */
    public function cancellationSupportTicket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'cancellation_support_ticket_id');
    }

    /**
     * Keep rotation status and timestamps strongly typed for application flows.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RecoveryKeyChangeStatus::class,
            'requested_at' => 'datetime',
            'activates_at' => 'datetime',
            'activated_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
