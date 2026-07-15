<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $old_email
 * @property string $new_email
 * @property string $report_token_hash
 * @property Carbon $changed_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property int|null $support_ticket_id
 * @property Carbon|null $reported_at
 */
class UserRecoveryKeyEmailChange extends Model
{
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'old_email',
        'new_email',
        'report_token_hash',
        'changed_at',
        'ip_address',
        'user_agent',
        'support_ticket_id',
        'reported_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'report_token_hash',
    ];

    /**
     * Link the email change to the public account that was updated.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Link the support ticket created only after the old mailbox owner reports the change.
     *
     * @return BelongsTo<SupportTicket, $this>
     */
    public function supportTicket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class);
    }

    /**
     * Keep recovery-key email change timestamps strongly typed.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
            'reported_at' => 'datetime',
        ];
    }
}
