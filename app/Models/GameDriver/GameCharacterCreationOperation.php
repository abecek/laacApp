<?php

declare(strict_types=1);

namespace App\Models\GameDriver;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $state
 * @property string $request_fingerprint
 * @property string|null $external_character_id
 */
final class GameCharacterCreationOperation extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'link_id' => 'integer', 'sex' => 'integer'];
    }
}
