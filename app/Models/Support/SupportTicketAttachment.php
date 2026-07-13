<?php

declare(strict_types=1);

namespace App\Models\Support;

use App\Models\User;
use Database\Factories\Support\SupportTicketAttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Support attachment metadata points at private storage files and never stores binary content in the database.
 *
 * @property int $id
 * @property int $support_ticket_id
 * @property int $support_ticket_message_id
 * @property int|null $uploaded_by_public_user_id
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property Carbon|null $retention_removed_at
 * @property string|null $retention_mode
 * @property string|null $archived_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SupportTicketAttachment extends Model
{
    /** @use HasFactory<SupportTicketAttachmentFactory> */
    use HasFactory;

    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'support_ticket_id',
        'support_ticket_message_id',
        'uploaded_by_public_user_id',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'retention_removed_at',
        'retention_mode',
        'archived_path',
    ];

    /**
     * Link attachment metadata to its ticket.
     *
     * @return BelongsTo<SupportTicket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    /**
     * Link attachment metadata to the exact message where it was uploaded.
     *
     * @return BelongsTo<SupportTicketMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportTicketMessage::class, 'support_ticket_message_id');
    }

    /**
     * Track which authenticated public user uploaded the file when available.
     *
     * @return BelongsTo<User, $this>
     */
    public function uploadedByPublicUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_public_user_id');
    }

    /**
     * Report whether retention removed the hot-storage preview file.
     */
    public function wasRemovedByRetention(): bool
    {
        return $this->retention_removed_at !== null;
    }

    /**
     * Keep attachment size typed for admin read models.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'retention_removed_at' => 'datetime',
        ];
    }
}
