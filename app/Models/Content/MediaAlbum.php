<?php

declare(strict_types=1);

namespace App\Models\Content;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Internal organizational group for reusable Media Library assets.
 *
 * @property int $id
 * @property string $name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, MediaAsset> $assets
 */
class MediaAlbum extends Model
{
    protected $connection = 'app';

    protected $fillable = ['name'];

    /** @return BelongsToMany<MediaAsset, $this> */
    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'media_album_asset')->withTimestamps();
    }
}
