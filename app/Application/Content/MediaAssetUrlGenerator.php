<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Models\Content\MediaAsset;
use App\Models\Content\MediaAssetVariant;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;

final readonly class MediaAssetUrlGenerator
{
    public function __construct(
        private FilesystemFactory $filesystems,
        private ContentMediaConfiguration $configuration,
    ) {}

    /** Resolve a stable UUID or a legacy managed path into its current delivery URL. */
    public function forIdentifier(string $identifier, ?string $variant = null): ?string
    {
        $asset = null;

        if ($this->looksLikeUuid($identifier)) {
            $asset = MediaAsset::query()
                ->withTrashed()
                ->with('variants')
                ->where('uuid', $identifier)
                ->whereNull('purged_at')
                ->first();
        }

        if ($asset instanceof MediaAsset) {
            return $asset->gallery_only ? null : $this->forAsset($asset, $variant);
        }

        if (! $this->configuration->managesPath($identifier)) {
            return null;
        }

        $disk = $this->filesystems->disk($this->configuration->disk());

        return $disk->url($identifier);
    }

    public function forAsset(MediaAsset $asset, ?string $variant = null): ?string
    {
        if ($asset->purged_at !== null) {
            return null;
        }

        if ($asset->gallery_only) {
            return route('admin.gallery.asset', ['asset' => $asset->uuid, 'variant' => $variant ?? 'original']);
        }

        if ($variant !== null) {
            $representation = $asset->variants->firstWhere('key', $variant);

            if ($representation instanceof MediaAssetVariant) {
                return $this->filesystems->disk($representation->disk)->url($representation->path);
            }
        }

        return $this->filesystems->disk($asset->disk)->url($asset->path);
    }

    private function looksLikeUuid(string $identifier): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $identifier,
        ) === 1;
    }
}
