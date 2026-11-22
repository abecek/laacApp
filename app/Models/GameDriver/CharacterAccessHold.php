<?php

declare(strict_types=1);

namespace App\Models\GameDriver;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property int|null $character_id
 * @property int|null $admin_id
 * @property array<string, string>|null $account_scope
 * @property string|null $player_reason
 * @property string $reason
 * @property bool|null $active
 * @property string|null $pending_command_id
 * @property Carbon|null $source_restricted_at
 * @property-read GameCharacter|null $character
 */
final class CharacterAccessHold extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected $keyType = 'string';

    public $incrementing = false;

    /** @return BelongsTo<GameCharacter, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(GameCharacter::class);
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'account_scope' => 'array',
            'source_restricted_at' => 'datetime',
        ];
    }
}
