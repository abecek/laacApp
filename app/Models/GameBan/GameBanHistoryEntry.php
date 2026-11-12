<?php

declare(strict_types=1);

namespace App\Models\GameBan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Read-only union projection, never an operation journal row.
 *
 * @property string|null $admin_display_name
 * @property-read GameAccountBanOperation|null $operation
 */
final class GameBanHistoryEntry extends Model
{
    protected $connection = 'app';

    protected $table = 'ban_history_entries';

    /** @return BelongsTo<GameAccountBanOperation, $this> */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(GameAccountBanOperation::class, 'operation_id');
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime', 'after_expires_at' => 'integer',
            'banned_at' => 'integer', 'ended_at' => 'integer',
        ];
    }
}
