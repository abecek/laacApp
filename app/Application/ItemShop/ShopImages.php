<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\Content\MediaAssetUrlGenerator;
use App\Models\ItemShop\ShopProduct;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ShopImages
{
    public const string DIRECTORY = 'item-shop/images';

    public const array VARIANTS = ['female', 'male'];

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

    /**
     * Resolve both catalog previews or the one for the chosen character. Use shared art for missing variants.
     *
     * @return array<string, string>
     */
    public function getProductPreviews(ShopProduct $product, ?string $sex = null): array
    {
        $definition = $product->definition;
        $shared = $this->getUrl($definition);
        if (! $product->type->isCosmetic() || ($definition['shared_image'] ?? true)) {
            return $shared === null ? [] : ['shared' => $shared];
        }

        $variant = match ($sex) {
            '0', 'female' => 'female',
            '1', 'male' => 'male',
            default => null,
        };
        $previews = [];
        foreach ($variant === null ? self::VARIANTS : [$variant] as $key) {
            $url = $this->getUrl($definition['previews'][$key] ?? []) ?? $shared;
            if ($url !== null) {
                $previews[$key] = $url;
            }
        }

        if ($shared !== null && $previews === ['female' => $shared, 'male' => $shared]) {
            return ['shared' => $shared];
        }

        return $previews;
    }

    /**
     * Find Media Library references in the product image, items and cosmetic variants.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, string> References keyed by their path in the definition.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Flatten the validated definition with the framework array helper.
     */
    public function getMediaAssetReferences(array $definition): array
    {
        $references = [];
        foreach (Arr::dot($definition) as $path => $value) {
            if (is_string($value) && ($path === 'media_asset' || str_ends_with($path, '.media_asset'))) {
                $references[$path] = $value;
            }
        }

        return $references;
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
