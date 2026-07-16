<?php

declare(strict_types=1);

namespace App\Models\Support;

use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPriority;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Models\AdminUser;
use App\Models\User;
use Database\Factories\Support\SupportTicketFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Immutable support ticket header stored only in the Laravel application database.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 *
 * @property int $id
 * @property int|null $public_user_id
 * @property SupportTicketPublicAccessMode $public_access_mode
 * @property int|null $assigned_admin_user_id
 * @property SupportTicketCategoryKey $category
 * @property SupportTicketStatus $status
 * @property SupportTicketPriority|null $priority
 * @property string $subject
 * @property string $contact_email
 * @property string $contact_email_hash
 * @property int|null $game_position_x
 * @property int|null $game_position_y
 * @property int|null $game_position_z
 * @property Carbon|null $closed_at
 * @property Carbon|null $last_public_reply_at
 * @property Carbon|null $last_admin_reply_at
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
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
        'public_access_mode',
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
     * Load guest thread-access tokens used for email-based support follow-ups.
     *
     * @return HasMany<SupportTicketGuestAccessToken, $this>
     */
    public function guestAccessTokens(): HasMany
    {
        return $this->hasMany(SupportTicketGuestAccessToken::class);
    }

    /**
     * Load duplicate links where this ticket is the lower-ID side of the normalized pair.
     *
     * @return HasMany<SupportTicketDuplicateLink, $this>
     */
    public function duplicateLinksAsSource(): HasMany
    {
        return $this->hasMany(SupportTicketDuplicateLink::class, 'support_ticket_id');
    }

    /**
     * Load duplicate links where this ticket is the higher-ID side of the normalized pair.
     *
     * @return HasMany<SupportTicketDuplicateLink, $this>
     */
    public function duplicateLinksAsDuplicate(): HasMany
    {
        return $this->hasMany(SupportTicketDuplicateLink::class, 'duplicate_support_ticket_id');
    }

    /**
     * Return all tickets linked as duplicates of this ticket, regardless of normalized pair side.
     *
     * @return Collection<int, SupportTicket>
     */
    public function linkedDuplicateTickets(): Collection
    {
        $sourceTickets = $this->duplicateLinksAsSource()
            ->with('duplicateTicket')
            ->get()
            ->pluck('duplicateTicket');
        $duplicateTickets = $this->duplicateLinksAsDuplicate()
            ->with('ticket')
            ->get()
            ->pluck('ticket');

        return $sourceTickets
            ->merge($duplicateTickets)
            ->filter()
            ->sortBy('id')
            ->values();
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
            'public_access_mode' => SupportTicketPublicAccessMode::class,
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
