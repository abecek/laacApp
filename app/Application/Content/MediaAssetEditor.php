<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Content\MediaAsset;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class MediaAssetEditor
{
    public function __construct(
        private Factory $validator,
        private DatabaseManager $database,
        private AdminPermissionChecker $permissions,
        private MediaAlbumEditor $albums,
        private MediaAssetUsageCatalog $usage,
        private RecordAdminUserActivity $activity,
    ) {}

    /** Update non-storage editorial metadata without changing the stable asset identity. */
    /** @throws Throwable */
    public function update(AdminUser $actor, MediaAsset $asset, array $data): MediaAsset
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::ContentMediaUpdate), 403);
        $validated = $this->validator->make($data, [
            'display_name' => ['nullable', 'string', 'max:255'],
            'album_ids' => ['sometimes', 'array'],
        ])->validate();

        return $this->database->connection('app')->transaction(function () use ($actor, $asset, $validated): MediaAsset {
            $asset->update([
                'display_name' => is_string($validated['display_name'] ?? null)
                    && trim($validated['display_name']) !== ''
                    ? trim($validated['display_name'])
                    : null,
            ]);
            if (array_key_exists('album_ids', $validated)) {
                $this->albums->syncAsset($actor, $asset, $validated['album_ids']);
            }
            $this->activity->record(
                $actor,
                AdminUserActivityType::MediaAssetUpdated,
                'media_asset',
                $asset->getKey(),
                ['changed_fields' => array_key_exists('album_ids', $validated)
                    ? ['display_name', 'albums']
                    : ['display_name']],
            );

            return $asset->fresh(['albums', 'variants']) ?? $asset;
        });
    }

    /**
     * Retire an unused asset under the same row lock as writers that attach Media Library assets.
     *
     * @throws ValidationException When saved content still references the asset.
     * @throws Throwable If the retirement or its activity record cannot be saved.
     */
    public function delete(AdminUser $actor, MediaAsset $asset): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::ContentMediaDelete), 403);
        $this->database->connection('app')->transaction(function () use ($actor, $asset): void {
            $asset = MediaAsset::query()->lockForUpdate()->findOrFail($asset->getKey());
            $usageCount = $this->usage->count($asset);
            if ($usageCount > 0) {
                throw ValidationException::withMessages([
                    'record' => 'This image is still used by saved content and cannot be deleted.',
                ]);
            }

            $asset->delete();
            $this->activity->record(
                $actor,
                AdminUserActivityType::MediaAssetDeleted,
                'media_asset',
                $asset->getKey(),
                ['usage_count' => $usageCount],
            );
        }, 3);
    }

    public function restore(AdminUser $actor, MediaAsset $asset): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::ContentMediaDelete), 403);
        abort_if($asset->purged_at !== null, 409);
        $asset->restore();
        $this->activity->record(
            $actor,
            AdminUserActivityType::MediaAssetRestored,
            'media_asset',
            $asset->getKey(),
        );
    }
}
