<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\Content\MediaAssetUrlGenerator;
use Illuminate\Filesystem\FilesystemManager;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ShopImages
{
    public const string DIRECTORY = 'item-shop/images';

    public function __construct(
        private FilesystemManager $storage,
        private MediaAssetUrlGenerator $media,
    ) {}

    public function isUpload(string $path): bool
    {
        return preg_match('~^'.self::DIRECTORY.'/[0-9A-Za-z_-]+\.(png|webp|gif|jpe?g)$~Di', $path) === 1;
    }

    /** @param array<string,mixed> $fields */
    public function getUrl(array $fields): ?string
    {
        $path = $fields['image'] ?? null;
        if (is_string($path) && $this->isUpload($path)) {
            return route('shop.image', ['image' => basename($path)]);
        }
        $media = $fields['media_asset'] ?? null;

        return is_string($media) ? $this->media->forIdentifier($media) : null;
    }

    public function respond(string $image): StreamedResponse
    {
        $path = self::DIRECTORY.'/'.$image;
        $disk = $this->storage->disk('local');
        abort_unless($this->isUpload($path) && $disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
