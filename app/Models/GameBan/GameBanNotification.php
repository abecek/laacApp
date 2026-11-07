<?php

declare(strict_types=1);

namespace App\Models\GameBan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $event
 * @property int $user_id
 * @property int $link_id
 * @property string $recipient_email
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property string $external_account_id
 * @property string $identity_fingerprint
 * @property int $banned_at
 * @property int|null $expires_at
 * @property int|null $previous_expires_at
 * @property string|null $reason
 * @property string|null $moderator_name
 * @property Carbon|null $sent_at
 * @property Carbon|null $discarded_at
 */
final class GameBanNotification extends Model
{
    protected $connection = 'app';

    protected $table = 'game_ban_notification_outbox';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'link_id' => 'integer', 'banned_at' => 'integer', 'expires_at' => 'integer',
            'sent_at' => 'datetime', 'discarded_at' => 'datetime',
            'previous_expires_at' => 'integer',
        ];
    }
}
