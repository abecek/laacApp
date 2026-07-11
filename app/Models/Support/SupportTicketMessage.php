<?php

declare(strict_types=1);

namespace App\Models\Support;

use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketEmailDeliveryStatus;
use App\Models\AdminUser;
use App\Models\User;
use Database\Factories\Support\SupportTicketMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Support message rows are append-only communication records linked to one support ticket.
 *
 * @property int $id
 * @property int $support_ticket_id
 * @property SupportMessageAuthorType $author_type
 * @property int|null $author_public_user_id
 * @property int|null $author_admin_user_id
 * @property string $body
 * @property bool $is_internal_note
 * @property SupportTicketEmailDeliveryStatus|null $email_delivery_status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $edited_at
 */
class SupportTicketMessage extends Model
{
    /** @use HasFactory<SupportTicketMessageFactory> */
    use HasFactory;

    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'support_ticket_id',
        'author_type',
        'author_public_user_id',
        'author_admin_user_id',
        'body',
        'is_internal_note',
        'email_delivery_status',
        'edited_at',
    ];

    /**
     * Link a message back to its ticket header.
     *
     * @return BelongsTo<SupportTicket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    /**
     * Link a public-authored message to the authenticated public user when available.
     *
     * @return BelongsTo<User, $this>
     */
    public function authorPublicUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_public_user_id');
    }

    /**
     * Leave room for future admin-authored replies without adding that workflow in Milestone 7.0.
     *
     * @return BelongsTo<AdminUser, $this>
     */
    public function authorAdminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'author_admin_user_id');
    }

    /**
     * Link attachment metadata created for this specific message.
     *
     * @return HasMany<SupportTicketAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(SupportTicketAttachment::class, 'support_ticket_message_id');
    }

    /**
     * Keep author type strongly typed for application workflows.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'author_type' => SupportMessageAuthorType::class,
            'is_internal_note' => 'boolean',
            'email_delivery_status' => SupportTicketEmailDeliveryStatus::class,
            'edited_at' => 'datetime',
        ];
    }
}
