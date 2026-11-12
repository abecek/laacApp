<?php

declare(strict_types=1);

namespace App\Models\GameDriver;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Explicit administrative disconnect intent; it never changes ban, character or portal ownership data.
 *
 * @property int $id
 * @property string $state
 * @property string|null $result_code
 * @property string $bridge_operation_id
 * @property-read GameCharacter|null $character
 */
final class GameCharacterKickOperation extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    /** @return BelongsTo<GameCharacter, $this> Retain source/audit identity even when the local character is purged. */
    public function character(): BelongsTo
    {
        return $this->belongsTo(GameCharacter::class, 'character_id');
    }
}
