<?php

declare(strict_types=1);

namespace App\Models\GameDriver;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int|null $game_character_id
 * @property int|null $user_id
 * @property string $kind
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property int $size_bytes
 * @property int $width
 * @property int $height
 */
final class CharacterProfileImage extends Model
{
    protected $connection = 'app';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['game_character_id' => 'integer', 'user_id' => 'integer', 'width' => 'integer',
            'height' => 'integer', 'size_bytes' => 'integer'];
    }
}
