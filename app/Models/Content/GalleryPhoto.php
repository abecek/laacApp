<?php

declare(strict_types=1);

namespace App\Models\Content;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $media_album_id
 * @property int $media_asset_id
 * @property bool $is_published
 * @property int $sort_order
 * @property array<string, string> $alt
 * @property-read MediaAsset|null $asset
 * @property-read MediaAlbum $album
 */
final class GalleryPhoto extends Model
{
    protected $connection = 'app';

    protected $fillable = ['media_asset_id', 'is_published', 'sort_order', 'alt'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'alt' => 'array'];
    }

    /** Resolve the single alt text, including data saved before the field was shared across languages. */
    public function getAltText(string $defaultLocale): string
    {
        $text = trim($this->alt['default'] ?? $this->alt[$defaultLocale] ?? '');

        return $text !== '' ? $text : ($this->asset?->getDisplayLabel() ?? __('Gallery photo'));
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }

    /** @return BelongsTo<MediaAlbum, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(MediaAlbum::class, 'media_album_id');
    }

    /** @param Builder<GalleryPhoto> $query */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_published', true)
            ->whereHas('asset', function (Builder $asset): void {
                $asset->whereNull('purged_at')
                    ->whereHas('variants', fn (Builder $variant): Builder => $variant->where('key', 'thumbnail'));
            });
    }
}
