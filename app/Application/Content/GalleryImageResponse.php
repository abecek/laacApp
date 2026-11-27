<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Models\Content\MediaAsset;
use App\Models\Content\MediaAssetVariant;
use Illuminate\Contracts\Filesystem\Factory;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class GalleryImageResponse
{
    public function __construct(private Factory $filesystems) {}

    /** Stream a trusted image only after the caller has authorized the specific use. */
    public function send(MediaAsset $asset, string $variant): StreamedResponse
    {
        $image = $variant === 'original' ? $asset : $asset->variants->firstWhere('key', $variant);
        abort_unless($image instanceof MediaAsset || $image instanceof MediaAssetVariant, 404);
        abort_unless(in_array($image->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true), 404);
        $disk = $this->filesystems->disk($image->disk);
        $stream = $disk->readStream($image->path);
        abort_unless(is_resource($stream), 404);

        return response()->stream(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $image->mime_type,
            'Content-Length' => (string) $image->size_bytes,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
