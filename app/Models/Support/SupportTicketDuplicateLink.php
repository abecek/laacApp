<?php

declare(strict_types=1);

namespace App\Models\Support;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Normalized duplicate-ticket link stored as a sorted support-ticket ID pair.
 *
 * @property int $id
 * @property int $support_ticket_id
 * @property int $duplicate_support_ticket_id
 * @property int|null $created_by_admin_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SupportTicketDuplicateLink extends Model
{
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'support_ticket_id',
        'duplicate_support_ticket_id',
        'created_by_admin_user_id',
    ];

    /**
     * Link to the lower-ID ticket in the normalized pair.
     *
     * @return BelongsTo<SupportTicket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    /**
     * Link to the higher-ID ticket in the normalized pair.
     *
     * @return BelongsTo<SupportTicket, $this>
     */
    public function duplicateTicket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'duplicate_support_ticket_id');
    }

    /**
     * Track the admin who created the duplicate link when available.
     *
     * @return BelongsTo<AdminUser, $this>
     */
    public function createdByAdminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_user_id');
    }
}
