<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Private delivery intent, unique per displaced bank reservation, not a public bidder identity.
 *
 * @property int $id
 * @property int $hold_id
 * @property int $user_id
 * @property int $link_id
 * @property string $recipient_email
 * @property string $house_name
 * @property string $character_name
 * @property int $bid_amount
 * @property int $higher_amount
 * @property Carbon|null $sent_at
 * @property Carbon|null $discarded_at
 */
final class HouseOutbidMail extends Model
{
    protected $connection = 'app';

    protected $table = 'house_outbid_mail_outbox';

    protected $guarded = [];

    /** Preserve exact amounts and distinguish SMTP delivery from discarded private recipients. */
    protected function casts(): array
    {
        return ['bid_amount' => 'integer', 'higher_amount' => 'integer',
            'sent_at' => 'datetime', 'discarded_at' => 'datetime'];
    }
}
