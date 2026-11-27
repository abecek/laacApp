<?php

declare(strict_types=1);

namespace App\Models\Content;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Storage-neutral metadata for one reusable public editorial image.
 *
 * The UUID is embedded in content. Disk and path remain replaceable infrastructure details.
 *
 * @property int $id
 * @property string $uuid
 * @property string|null $display_name
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property string $extension
 * @property int $size_bytes
 * @property int $width
 * @property int $height
 * @property string $checksum_sha256
 * @property int|null $uploaded_by_admin_user_id
 * @property bool $gallery_only
 * @property Carbon|null $purged_at
 * @property Carbon|null $deleted_at
 * @property-read AdminUser|null $uploader
 * @property-read Collection<int, MediaAlbum> $albums
 * @property-read Collection<int, MediaAssetVariant> $variants
 */
class MediaAsset extends Model
{
    use SoftDeletes;

    protected $connection = 'app';

    protected $fillable = ['display_name'];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'purged_at' => 'immutable_datetime',
            'gallery_only' => 'boolean',
        ];
    }

    public function getDisplayLabel(): string
    {
        $name = trim($this->display_name ?? '');

        return $name !== '' ? $name : 'Image #'.$this->id;
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'uploaded_by_admin_user_id');
    }

    /** @return BelongsToMany<MediaAlbum, $this> */
    public function albums(): BelongsToMany
    {
        return $this->belongsToMany(MediaAlbum::class, 'media_album_asset')->withTimestamps();
    }

    /** @return HasMany<MediaAssetVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(MediaAssetVariant::class);
    }
}
