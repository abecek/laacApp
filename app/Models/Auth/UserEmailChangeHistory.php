<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Domain\Account\EmailChangeMethod;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Read-only projection of authenticated and recovery-key email-change requests.
 *
 * @property int $id
 * @property int $user_id
 * @property EmailChangeMethod $method
 * @property string $old_email
 * @property string $new_email
 * @property string $status
 * @property Carbon $requested_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $changed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $reported_at
 * @property int|null $support_ticket_id
 */
class UserEmailChangeHistory extends Model
{
    protected $connection = 'app';

    protected $table = 'user_email_change_history';

    public $timestamps = false;

    /**
     * Link the unified history row to its public account.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Link reported changes to the external security ticket visible to admins.
     *
     * @return BelongsTo<SupportTicket, $this>
     */
    public function supportTicket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class);
    }

    /**
     * Keep the source method and common timestamps strongly typed.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => EmailChangeMethod::class,
            'requested_at' => 'datetime',
            'expires_at' => 'datetime',
            'changed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reported_at' => 'datetime',
        ];
    }
}
