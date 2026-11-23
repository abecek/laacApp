<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @phpstan-type RentMailPayload (
 *     array{kind: 'review', houseId: int, houseName: string, amount: int}
 *     |array{kind: 'repossession', label: string, reason: string, itemRecipientId: int|null}
 * )
 *
 * @property int $id
 * @property string $event_key
 * @property int $user_id
 * @property string $recipient_email
 * @property RentMailPayload $payload
 * @property Carbon|null $sent_at
 * @property Carbon|null $discarded_at
 * @property int $next_attempt_at
 */
final class HouseRentMail extends Model
{
    protected $connection = 'app';

    protected $table = 'house_rent_mail';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'sent_at' => 'datetime',
            'discarded_at' => 'datetime',
            'next_attempt_at' => 'integer',
        ];
    }
}
