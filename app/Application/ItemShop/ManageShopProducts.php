<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\ItemShop\ShopProductType;
use App\Models\AdminUser;
use App\Models\Content\MediaAsset;
use App\Models\ItemShop\ShopProduct;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class ManageShopProducts
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private Factory $validation,
        private ShopImages $images,
        private DatabaseManager $database,
        private RecordAdminUserActivity $activity,
    ) {}

    /**
     * Validate the same catalog fields for the edit dialog and a portable archive.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException When the offer cannot be published with these settings.
     */
    public function validate(array $input): array
    {
        $product = $this->validation->make($input, [
            'sku' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/D'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:4000'],
            'state' => ['required', 'in:active,paused,disabled'],
            'type' => ['required', 'in:item,bundle,premium,mount,outfit,addon'],
            'price' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:'.ShopProduct::MAX_SORT_ORDER],
            'promotion_price' => ['nullable', 'required_with:promotion_starts_at,promotion_ends_at',
                'integer', 'min:1', 'lt:price'],
            'promotion_starts_at' => ['nullable', 'required_with:promotion_price', 'date'],
            'promotion_ends_at' => ['nullable', 'required_with:promotion_price', 'date', 'after:promotion_starts_at'],
            'promotion_description' => ['nullable', 'string', 'max:2000'],
            'definition' => ['required', 'array'],
        ])->validate();

        $type = ShopProductType::from($product['type']);
        $definition = $product['definition'];
        $idRules = ['required', 'integer', 'min:1', 'max:65535'];
        $legacy = $type->isOutfit() && isset($definition['id'])
            && ! array_key_exists('female_look_type', $definition) && ! array_key_exists('male_look_type', $definition);
        if ($legacy) {
            $product['state'] = 'disabled';
        }
        $outfitRules = $legacy
            ? ['definition.id' => $idRules]
            : ['definition.female_look_type' => $idRules, 'definition.male_look_type' => $idRules];

        $rules = match ($type) {
            ShopProductType::Item, ShopProductType::Bundle => [
                'definition.items' => ['required', 'array', $type === ShopProductType::Item ? 'size:1' : 'max:30'],
                'definition.items.*.id' => ['required', 'integer', 'min:1', 'max:65535'],
                'definition.items.*.count' => ['required', 'integer', 'min:1', 'max:10000'],
                'definition.items.*.name' => ['required', 'string', 'max:120'],
                ...($type === ShopProductType::Bundle
                    ? ['definition.container_id' => ['required', 'integer', 'min:1', 'max:65535']]
                    : []),
            ],
            ShopProductType::Premium => ['definition.days' => ['required', 'integer', 'min:1', 'max:365']],
            ShopProductType::Mount => ['definition.id' => $idRules],
            ShopProductType::Outfit => $outfitRules,
            ShopProductType::Addon => $outfitRules + ['definition.addon' => ['required', 'integer', 'in:1,2,3']],
        };
        $this->validation->make($product, $rules + [
            'definition.shared_image' => ['nullable', 'boolean'],
            'definition.previews' => ['nullable', 'array:female,male'],
            'definition.previews.*' => ['nullable', 'array'],
        ])->validate();
        $normalized = $this->getImages($definition, 'definition') + $this->getPreviewImages($definition, $type);
        $product['definition'] = $normalized + ($type->isParcel()
            ? $this->getParcelFields($definition, $type)
            : array_map(intval(...), Arr::only($definition, array_map(
                fn (string $field): string => substr($field, strlen('definition.')),
                array_keys($rules),
            ))));

        return $product;
    }

    /** @param array<string,mixed> $definition @return array<string,mixed> */
    private function getParcelFields(array $definition, ShopProductType $type): array
    {
        $normalized = ['items' => []];
        foreach (array_values($definition['items']) as $index => $item) {
            $values = Arr::only($item, ['id', 'count', 'name', 'action_id']);
            $values['id'] = (int) $values['id'];
            $values['count'] = (int) $values['count'];
            $values['action_id'] = is_scalar($values['action_id'] ?? null) ? (string) $values['action_id'] : null;
            $normalized['items'][] = $values + $this->getImages($item, "definition.items.$index");
        }
        if ($type === ShopProductType::Bundle) {
            $normalized['container_id'] = (int) $definition['container_id'];
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws Throwable
     */
    public function save(AdminUser $actor, ?ShopProduct $existing, array $input): ShopProduct
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::ShopProductsManage), 403);
        $data = $this->validate($input);
        $sameSku = ShopProduct::query()->where('sku', $data['sku'])
            ->when($existing !== null, fn (Builder $query): Builder => $query->whereKeyNot($existing?->id))
            ->exists();
        if ($sameSku) {
            throw ValidationException::withMessages(['sku' => 'A product already uses this SKU.']);
        }

        return $this->database->connection('app')->transaction(function () use ($data, $existing, $actor): ShopProduct {
            $this->lockMediaAssetReferences($data['definition']);
            $product = $existing ?? new ShopProduct;
            if ($existing === null || array_key_exists('sort_order', $data)) {
                $data['sort_order'] ??= $this->getNextSortOrder();
            }
            $product->fill($data)->save();
            $action = $existing === null ? AdminUserActivityType::ShopProductCreated : AdminUserActivityType::ShopProductUpdated;
            $this->activity->record($actor, $action, 'shop_product', $product->id);

            return $product;
        }, 3);
    }

    /**
     * Keep referenced assets available until the product save commits.
     *
     * @param  array<string, mixed>  $definition
     *
     * @throws ValidationException When a referenced asset is deleted before saving.
     */
    private function lockMediaAssetReferences(array $definition): void
    {
        $references = $this->images->getMediaAssetReferences($definition);
        if ($references === []) {
            return;
        }

        $available = MediaAsset::query()
            ->whereIn('uuid', array_values(array_unique($references)))
            ->where('gallery_only', false)
            ->whereNull('purged_at')
            ->orderBy('uuid')
            ->lockForUpdate()
            ->pluck('uuid')
            ->all();
        foreach (array_keys(array_diff($references, $available)) as $path) {
            throw ValidationException::withMessages(["definition.$path" => 'Invalid media library asset.']);
        }
    }

    /**
     * Append after the highest position, including hidden offers.
     *
     * @throws ValidationException When there is no room to append another position.
     */
    private function getNextSortOrder(): int
    {
        $lastProduct = ShopProduct::query()
            ->orderByDesc('sort_order')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first(['sort_order']);
        $nextPosition = ($lastProduct->sort_order ?? 0) + 10;
        if ($nextPosition > ShopProduct::MAX_SORT_ORDER) {
            throw ValidationException::withMessages([
                'sort_order' => __('Enter a sort order manually. The last product is too close to the limit.'),
            ]);
        }

        return $nextPosition;
    }

    /**
     * Normalize optional art without changing a cosmetic product's grant identifiers.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     *
     * @throws ValidationException When a preview contains an invalid image reference.
     */
    private function getPreviewImages(array $definition, ShopProductType $type): array
    {
        if (! $type->isCosmetic() || (bool) ($definition['shared_image'] ?? true)) {
            return [];
        }

        $images = ['shared_image' => false];
        foreach (ShopImages::VARIANTS as $sex) {
            $preview = $this->getImages($definition['previews'][$sex] ?? [], "definition.previews.{$sex}");
            if ($preview !== []) {
                $images['previews'][$sex] = $preview;
            }
        }

        return $images;
    }

    /** @param array<string,mixed> $input @return array<string,string> */
    private function getImages(array $input, string $field): array
    {
        $asset = $input['media_asset'] ?? null;
        $image = $input['image'] ?? null;
        $images = [];
        if (filled($image)) {
            if (! is_string($image) || ! $this->images->isUpload($image)) {
                throw ValidationException::withMessages(["$field.image" => 'Invalid shop image.']);
            }
            $images['image'] = $image;
        }
        if (filled($asset)) {
            if (! is_string($asset) || ! MediaAsset::query()->where('uuid', $asset)->where('gallery_only', false)
                ->whereNull('purged_at')->exists()) {
                throw ValidationException::withMessages(["$field.media_asset" => 'Invalid media library asset.']);
            }
            $images['media_asset'] = $asset;
        }

        return $images;
    }
}
