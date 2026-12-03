<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Models\Content\MediaAsset;
use Closure;
use ErrorException;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ShopArchiveImages
{
    public const int MAX_BYTES = 2_097_152;

    private const array TYPES = [
        IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif', IMAGETYPE_JPEG => 'jpg',
    ];

    public function __construct(private FilesystemManager $storage) {}

    /**
     * Process variant previews and the shared image through the same archive validation.
     *
     * @param  array<string, mixed>  $definition
     * @param  Closure(array<string, mixed>): array<string, mixed>  $map
     * @return array<string, mixed>
     */
    public function mapProductPreviews(array $definition, Closure $map): array
    {
        foreach (ShopImages::VARIANTS as $sex) {
            $preview = $definition['previews'][$sex] ?? null;
            if (is_array($preview)) {
                $definition['previews'][$sex] = $map($preview);
            }
        }

        return $map($definition);
    }

    /** @param array<string,mixed> $fields @return array<string,mixed> */
    public function export(array $fields, ZipArchive $zip): array
    {
        $asset = isset($fields['media_asset'])
            ? MediaAsset::query()->where('uuid', $fields['media_asset'])->where('gallery_only', false)->first()
            : null;
        $path = $fields['image'] ?? $asset?->path;
        $result = Arr::except($fields, ['image', 'media_asset']);
        if ($path === null) {
            return $result;
        }
        $disk = $this->storage->disk(isset($fields['image']) ? 'local' : $asset?->disk);
        if (! $disk->exists($path) || $disk->size($path) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['archive' => 'A catalog image is missing or too large.']);
        }
        $bytes = $disk->get($path) ?? '';
        $name = $this->getImageName($bytes);
        if ($zip->locateName($name) === false && ! $zip->addFromString($name, $bytes)) {
            throw new RuntimeException('Could not write an image to the catalog archive.');
        }
        $result['image'] = $name;

        return $result;
    }

    /** @return array{path:string,bytes:string} */
    public function read(ZipArchive $zip, mixed $name): array
    {
        $bytes = is_string($name) && $this->isImageEntry($name)
            ? $zip->getFromName($name, self::MAX_BYTES + 1)
            : false;
        if ($bytes === false || strlen($bytes) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['archive' => 'An image in the catalog is missing or invalid.']);
        }

        return ['path' => ShopImages::DIRECTORY.'/'.basename($this->getImageName($bytes)), 'bytes' => $bytes];
    }

    public function isImageEntry(string $path): bool
    {
        return preg_match('~^images/[0-9A-Za-z_-]+\.(png|webp|gif|jpe?g)$~Di', $path) === 1;
    }

    public function store(string $path, string $bytes): void
    {
        if (! $this->storage->disk('local')->put($path, $bytes)) {
            throw new RuntimeException('Could not store a catalog image.');
        }
    }

    private function getImageName(string $bytes): string
    {
        try {
            $image = getimagesizefromstring($bytes);
        } catch (ErrorException) {
            $image = false;
        }
        $extension = $image === false ? null : (self::TYPES[$image[2]] ?? null);
        if ($image === false || $extension === null || $image[0] > 4_096 || $image[1] > 4_096) {
            throw ValidationException::withMessages(['archive' => 'Catalog images must be PNG, WebP, GIF or JPEG.']);
        }

        return 'images/'.hash('sha256', $bytes).'.'.$extension;
    }
}
