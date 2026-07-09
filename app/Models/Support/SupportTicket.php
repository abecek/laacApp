<?php

declare(strict_types=1);

namespace App\Models\Support;

use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPriority;
use App\Domain\Support\SupportTicketStatus;
use App\Models\AdminUser;
use App\Models\User;
use Database\Factories\Support\SupportTicketFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Immutable support ticket header stored only in the Laravel application database.
 */
class SupportTicket extends Model
{
    /** @use HasFactory<SupportTicketFactory> */
    use HasFactory;

    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'public_user_id',
        'assigned_admin_user_id',
        'category',
        'status',
        'priority',
        'subject',
        'contact_email',
        'contact_email_hash',
        'game_position_x',
        'game_position_y',
        'game_position_z',
        'closed_at',
        'last_public_reply_at',
        'last_admin_reply_at',
        'last_activity_at',
    ];

    /**
     * Keep raw contact email out of accidental JSON payloads and debug dumps.
     *
     * @var list<string>
     */
    protected $hidden = [
        'contact_email',
        'contact_email_hash',
    ];

    /**
     * Link a ticket to the authenticated public user when the request came from an account session.
     *
     * @return BelongsTo<User, $this>
     */
    public function publicUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'public_user_id');
    }

    /**
     * Link a ticket to the currently assigned admin owner when assignment is used.
     *
     * @return BelongsTo<AdminUser, $this>
     */
    public function assignedAdminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'assigned_admin_user_id');
    }

    /**
     * Load immutable ticket messages in creation order.
     *
     * @return HasMany<SupportTicketMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)
            ->orderBy('created_at');
    }

    /**
     * Resolve the first public message created together with the ticket.
     *
     * @return HasOne<SupportTicketMessage, $this>
     */
    public function firstMessage(): HasOne
    {
        return $this->hasOne(SupportTicketMessage::class)
            ->oldestOfMany('created_at');
    }

    /**
     * Load ticket attachments without forcing admin pages to traverse message collections manually.
     *
     * @return HasMany<SupportTicketAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(SupportTicketAttachment::class);
    }

    /**
     * Format a stable human-facing reference without introducing a separate ticket-number sequence.
     */
    public function reference(): string
    {
        return sprintf('ST-%06d', (int) $this->getKey());
    }

    /**
     * Keep support metadata strongly typed while staying Eloquent-friendly.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => SupportTicketCategoryKey::class,
            'status' => SupportTicketStatus::class,
            'priority' => SupportTicketPriority::class,
            'game_position_x' => 'integer',
            'game_position_y' => 'integer',
            'game_position_z' => 'integer',
            'closed_at' => 'datetime',
            'last_public_reply_at' => 'datetime',
            'last_admin_reply_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }
}
