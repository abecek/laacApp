<?php

declare(strict_types=1);

namespace App\Models\Content;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One generated representation of a media asset, stored independently from its stable UUID.
 *
 * @property int $id
 * @property int $media_asset_id
 * @property string $key
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property string $extension
 * @property int $size_bytes
 * @property int $width
 * @property int $height
 * @property string $checksum_sha256
 * @property-read MediaAsset $asset
 */
class MediaAssetVariant extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
