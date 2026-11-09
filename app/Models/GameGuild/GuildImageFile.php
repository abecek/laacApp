<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int|null $guild_id
 * @property string $path
 * @property int $size_bytes
 */
final class GuildImageFile extends Model
{
    protected $connection = 'app';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['guild_id' => 'integer', 'size_bytes' => 'integer'];
    }
}
