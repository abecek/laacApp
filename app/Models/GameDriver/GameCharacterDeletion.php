<?php

declare(strict_types=1);

namespace App\Models\GameDriver;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $user_id
 * @property int|null $link_id
 * @property int|null $character_id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property string $external_character_id
 * @property string $external_account_id
 * @property string $account_name
 * @property string $character_name
 * @property string $recipient_email
 * @property string $state
 * @property string $source_fingerprint
 * @property int $marker
 * @property int $attempts
 * @property CarbonImmutable $due_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $completed_at
 * @property string|null $last_error
 */
final class GameCharacterDeletion extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['marker' => 'integer', 'attempts' => 'integer', 'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime', 'next_attempt_at' => 'immutable_datetime'];
    }
}
