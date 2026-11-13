<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Private mail metadata; never attach recipient addresses to the public recruitment-request model.
 *
 * @property int $id
 * @property int $request_id
 * @property int $user_id
 * @property int $link_id
 * @property string $recipient_email
 * @property Carbon|null $sent_at
 * @property Carbon|null $discarded_at
 */
final class GuildInvitationMail extends Model
{
    protected $connection = 'app';

    protected $table = 'guild_invitation_mail_outbox';

    protected $guarded = [];

    /** Keep delivery-state timestamps separate from business-request state. */
    protected function casts(): array
    {
        return ['request_id' => 'integer', 'user_id' => 'integer', 'link_id' => 'integer',
            'sent_at' => 'datetime', 'discarded_at' => 'datetime'];
    }
}
