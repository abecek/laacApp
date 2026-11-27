<?php

declare(strict_types=1);

namespace App\Models\Content;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Internal organizational group for reusable Media Library assets.
 *
 * @property int $id
 * @property string $name
 * @property string|null $gallery_slug
 * @property array<string, array{title?: string, description?: string}>|null $gallery_translations
 * @property bool $gallery_published
 * @property bool $gallery_in_sidebar
 * @property int $gallery_order
 * @property int|null $gallery_cover_asset_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, MediaAsset> $assets
 */
class MediaAlbum extends Model
{
    protected $connection = 'app';

    protected $fillable = ['name'];

    protected function casts(): array
    {
        return [
            'gallery_translations' => 'array',
            'gallery_published' => 'boolean',
            'gallery_in_sidebar' => 'boolean',
        ];
    }

    /** @return BelongsToMany<MediaAsset, $this> */
    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'media_album_asset')->withTimestamps();
    }

    /** @return HasMany<GalleryPhoto, $this> */
    public function galleryPhotos(): HasMany
    {
        return $this->hasMany(GalleryPhoto::class);
    }

    /** @param Builder<MediaAlbum> $query */
    public function scopeInGallery(Builder $query): void
    {
        $query->where('gallery_published', true)->whereNotNull('gallery_slug')
            ->whereHas('galleryPhotos', function (Builder $photos): void {
                /** @var Builder<GalleryPhoto> $photos */
                $photos->visible();
            });
    }
}
