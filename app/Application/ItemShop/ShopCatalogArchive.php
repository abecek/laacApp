<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Models\AdminUser;
use App\Models\ItemShop\ShopProduct;
use Closure;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;
use Throwable;
use ZipArchive;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ShopCatalogArchive
{
    private const int MAX_UNCOMPRESSED_BYTES = 52_428_800;

    public function __construct(
        private ShopArchiveImages $images,
        private DatabaseManager $database,
        private ManageShopProducts $products,
    ) {}

    /**
     * @param  iterable<ShopProduct>  $products
     *
     * @throws JsonException
     */
    public function export(iterable $products): string
    {
        $path = tempnam(sys_get_temp_dir(), 'laac-shop-');
        $zip = new ZipArchive;
        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the catalog archive.');
        }

        try {
            $entries = [];
            foreach ($products as $product) {
                if (count($entries) >= 500) {
                    throw ValidationException::withMessages(['archive' => 'The archive supports up to 500 products.']);
                }
                $row = $product->only(['sku', 'type', 'name', 'description', 'state', 'price', 'sort_order',
                    'promotion_price', 'promotion_starts_at', 'promotion_ends_at', 'promotion_description']);
                $row['type'] = $product->type->value;
                $definition = $product->definition;
                foreach ($definition['items'] ?? [] as $index => $item) {
                    $definition['items'][$index] = $this->images->export($item, $zip);
                }
                $row['definition'] = $this->images->mapProductPreviews(
                    $definition,
                    fn (array $fields): array => $this->images->export($fields, $zip),
                );
                $entries[] = $row;
            }
            $json = json_encode(['version' => 1, 'products' => $entries],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if (! $zip->addFromString('catalog.json', $json) || ! $zip->close()) {
                throw new RuntimeException('Could not write the catalog archive.');
            }

            return $path;
        } catch (Throwable $exception) {
            unlink($path);
            throw $exception;
        }
    }

    /** @return array{create:list<string>,update:list<string>} Validate every row and image before showing the plan. */
    public function preview(string $path): array
    {
        $entries = $this->read($path);
        $existing = ShopProduct::query()->whereIn('sku', array_column($entries, 'sku'))->pluck('sku')->all();
        $result = ['create' => [], 'update' => []];
        foreach ($entries as $entry) {
            $result[in_array($entry['sku'], $existing, true) ? 'update' : 'create'][] = $entry['sku'];
        }

        return $result;
    }

    /** Revalidate the archive before persisting its image files and catalog changes. */
    public function import(AdminUser $actor, string $path): void
    {
        $this->read($path);
        $entries = $this->read($path, fn (string $image, string $bytes) => $this->images->store($image, $bytes));
        $this->database->connection('app')->transaction(function () use ($entries, $actor): void {
            foreach ($entries as $data) {
                $product = ShopProduct::query()->where('sku', $data['sku'])->lockForUpdate()->first();
                $this->products->save($actor, $product, $data);
            }
        }, 3);
    }

    /**
     * @param  (Closure(string, string): void)|null  $store
     * @return list<array<string,mixed>>|array
     */
    private function read(string $path, ?Closure $store = null): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['archive' => 'Upload a readable ZIP archive.']);
        }

        try {
            $products = [];
            foreach ($this->readManifest($zip) as $entry) {
                $data = $this->readProduct($entry, $zip, $store);
                if (isset($products[$data['sku']])) {
                    throw ValidationException::withMessages(['archive' => 'A SKU occurs more than once in the archive.']);
                }
                $products[$data['sku']] = $data;
            }

            return array_values($products);
        } finally {
            $zip->close();
        }
    }

    /** @return list<mixed> */
    private function readManifest(ZipArchive $zip): array
    {
        $this->assertArchiveLimits($zip);
        $json = $zip->getFromName('catalog.json');
        $manifest = $json === false ? null : json_decode($json, true, 30);
        if (! is_array($manifest) || ($manifest['version'] ?? null) !== 1
            || ! is_array($manifest['products'] ?? null) || count($manifest['products']) > 500) {
            throw ValidationException::withMessages(['archive' => 'The catalog manifest is missing or unsupported.']);
        }

        return array_values($manifest['products']);
    }

    /**
     * @param  (Closure(string, string): void)|null  $store
     * @return array<string,mixed>
     */
    private function readProduct(mixed $entry, ZipArchive $zip, ?Closure $store): array
    {
        if (! is_array($entry) || ! is_array($entry['definition'] ?? null)) {
            throw ValidationException::withMessages(['archive' => 'The manifest contains an invalid product.']);
        }
        $definition = $entry['definition'];
        $items = $definition['items'] ?? [];
        if (! is_array($items) || count($items) > 30) {
            throw ValidationException::withMessages(['archive' => 'The manifest contains invalid product items.']);
        }
        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages(['archive' => 'The manifest contains an invalid item.']);
            }
            $definition['items'][$index] = $this->readImage($item, $zip, $store);
        }
        $entry['definition'] = $this->images->mapProductPreviews(
            $definition,
            fn (array $fields): array => $this->readImage($fields, $zip, $store),
        );

        return $this->products->validate($entry);
    }

    private function assertArchiveLimits(ZipArchive $zip): void
    {
        $files = [];
        $bytes = 0;
        if ($zip->numFiles > 3_000) {
            throw ValidationException::withMessages(['archive' => 'The archive contains too many files.']);
        }
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            if ($entry === false || isset($files[$entry['name']]) || $entry['size'] > ShopArchiveImages::MAX_BYTES
                || ! $this->isAllowedEntry($entry['name'])) {
                throw ValidationException::withMessages(['archive' => 'The archive contains an invalid file.']);
            }
            $files[$entry['name']] = true;
            $bytes += $entry['size'];
        }
        if ($bytes > self::MAX_UNCOMPRESSED_BYTES) {
            throw ValidationException::withMessages(['archive' => 'The uncompressed archive is too large.']);
        }
    }

    private function isAllowedEntry(string $name): bool
    {
        return in_array($name, ['catalog.json', 'images/'], true) || $this->images->isImageEntry($name);
    }

    /**
     * @param  array<string,mixed>  $fields
     * @param  (Closure(string, string): void)|null  $store
     * @return array<string,mixed>
     */
    private function readImage(array $fields, ZipArchive $zip, ?Closure $store): array
    {
        $name = $fields['image'] ?? null;
        unset($fields['image'], $fields['media_asset']);
        if ($name === null) {
            return $fields;
        }
        $image = $this->images->read($zip, $name);
        if ($store !== null) {
            $store($image['path'], $image['bytes']);
        }
        $fields['image'] = $image['path'];

        return $fields;
    }
}
