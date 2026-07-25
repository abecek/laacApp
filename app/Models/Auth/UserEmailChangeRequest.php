<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Domain\Account\EmailChangeMethod;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property EmailChangeMethod $method
 * @property string $old_email
 * @property string $new_email
 * @property string $confirmation_token_hash
 * @property string $security_token_hash
 * @property string $security_token_ciphertext
 * @property EmailChangeRequestStatus $status
 * @property Carbon $requested_at
 * @property Carbon $expires_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $cancelled_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property int|null $support_ticket_id
 * @property Carbon|null $reported_at
 */
class UserEmailChangeRequest extends Model
{
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'method',
        'old_email',
        'new_email',
        'confirmation_token_hash',
        'security_token_hash',
        'security_token_ciphertext',
        'status',
        'requested_at',
        'expires_at',
        'confirmed_at',
        'cancelled_at',
        'ip_address',
        'user_agent',
        'support_ticket_id',
        'reported_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'old_email',
        'new_email',
        'confirmation_token_hash',
        'security_token_hash',
        'security_token_ciphertext',
    ];

    /**
     * Link the request to the public account whose email may change.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Link a confirmed unauthorized change to its external security report.
     *
     * @return BelongsTo<SupportTicket, $this>
     */
    public function supportTicket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class);
    }

    /**
     * Keep lifecycle state and timestamps strongly typed.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => EmailChangeMethod::class,
            'status' => EmailChangeRequestStatus::class,
            'requested_at' => 'datetime',
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reported_at' => 'datetime',
        ];
    }
}
