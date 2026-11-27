<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\Rule;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class MediaAlbumEditor
{
    public function __construct(
        private Factory $validator,
        private DatabaseManager $database,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    public function save(AdminUser $actor, ?MediaAlbum $album, array $data): MediaAlbum
    {
        $this->assertCanUpdate($actor);
        $validated = $this->validator->make($data, [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('app.media_albums', 'name')->ignore($album?->getKey()),
            ],
        ])->validate();
        $name = trim((string) $validated['name']);
        $created = ! $album instanceof MediaAlbum;
        $nameChanged = $created || $album->name !== $name;
        $album ??= new MediaAlbum;
        $album->forceFill(['name' => $name])->save();

        if ($nameChanged) {
            $this->activity->record(
                $actor,
                $created ? AdminUserActivityType::MediaAlbumCreated : AdminUserActivityType::MediaAlbumRenamed,
                'media_album',
                $album->getKey(),
                $created ? [] : ['changed_fields' => ['name']],
            );
        }

        return $album;
    }

    public function delete(AdminUser $actor, MediaAlbum $album): void
    {
        $this->assertCanUpdate($actor);
        $albumId = $album->getKey();
        $this->database->connection('app')->transaction(function () use ($actor, $album): void {
            $record = MediaAlbum::query()->lockForUpdate()->findOrFail($album->id);
            if ($record->gallery_published || $record->galleryPhotos()->where('is_published', true)->exists()) {
                abort_unless($this->permissions->can($actor, AdminPermissionKey::GalleryPublish), 403);
            }
            $record->delete();
        });
        $this->activity->record(
            $actor,
            AdminUserActivityType::MediaAlbumDeleted,
            'media_album',
            $albumId,
        );
    }

    /**
     * Replace album membership for one asset without exposing persistence details to the UI.
     *
     * @param  array<int, mixed>  $albumIds
     */
    public function syncAsset(AdminUser $actor, MediaAsset $asset, array $albumIds): int
    {
        $this->assertCanUpdate($actor);
        $validatedIds = $this->validatedAlbumIds($albumIds);
        $currentIds = $asset->albums()->orderBy('media_albums.id')->pluck('media_albums.id')->map(
            static fn (mixed $id): int => (int) $id,
        )->all();

        if ($currentIds === $validatedIds) {
            return count($validatedIds);
        }

        $this->database->connection('app')->transaction(function () use ($actor, $asset, $validatedIds): void {
            $database = $this->database->connection('app');
            $removed = $database->table('media_album_asset')
                ->where('media_asset_id', $asset->id)
                ->whereNotIn('media_album_id', $validatedIds)
                ->lockForUpdate()
                ->pluck('media_album_id');
            $published = $database->table('gallery_photos')
                ->where('media_asset_id', $asset->id)
                ->whereIn('media_album_id', $removed)
                ->where('is_published', true)
                ->exists();
            if ($published) {
                abort_unless($this->permissions->can($actor, AdminPermissionKey::GalleryPublish), 403);
            }
            $asset->albums()->sync($validatedIds);
            $asset->touch();
        });
        $this->activity->record(
            $actor,
            AdminUserActivityType::MediaAssetAlbumsSynced,
            'media_asset',
            $asset->getKey(),
            ['album_count' => count($validatedIds)],
        );

        return count($validatedIds);
    }

    /**
     * @param  list<int>  $assetIds
     *
     * @throws Throwable
     */
    public function addAssets(AdminUser $actor, MediaAlbum $album, array $assetIds): int
    {
        return $this->changeBulkMembership($actor, $album, $assetIds, true);
    }

    /**
     * @param  list<int>  $assetIds
     *
     * @throws Throwable
     */
    public function removeAssets(AdminUser $actor, MediaAlbum $album, array $assetIds): int
    {
        return $this->changeBulkMembership($actor, $album, $assetIds, false);
    }

    /**
     * @param  array<int, mixed>  $albumIds
     * @return list<int>
     */
    private function validatedAlbumIds(array $albumIds): array
    {
        $validated = $this->validator->make(['album_ids' => $albumIds], [
            'album_ids' => ['array'],
            'album_ids.*' => ['integer', 'distinct', Rule::exists('app.media_albums', 'id')],
        ])->validate();
        $ids = array_map(static fn (mixed $id): int => (int) $id, $validated['album_ids']);
        sort($ids);

        return $ids;
    }

    /**
     * @param  list<int>  $assetIds
     *
     * @throws Throwable
     */
    private function changeBulkMembership(
        AdminUser $actor,
        MediaAlbum $album,
        array $assetIds,
        bool $add,
    ): int {
        $this->assertCanUpdate($actor);
        $validated = $this->validator->make(['asset_ids' => $assetIds], [
            'asset_ids' => ['array'],
            'asset_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('app.media_assets', 'id')->whereNull('deleted_at'),
            ],
        ])->validate();
        $ids = array_map(static fn (mixed $id): int => (int) $id, $validated['asset_ids']);
        $connection = $this->database->connection('app');
        $changed = $connection->transaction(function () use ($connection, $actor, $album, $ids, $add): int {
            $query = $connection->table('media_album_asset')
                ->where('media_album_id', $album->getKey())
                ->whereIn('media_asset_id', $ids);

            if (! $add) {
                $removed = (clone $query)->lockForUpdate()->pluck('media_asset_id');
                $published = $album->galleryPhotos()
                    ->whereIn('media_asset_id', $removed)
                    ->where('is_published', true)->exists();
                if ($published) {
                    abort_unless($this->permissions->can($actor, AdminPermissionKey::GalleryPublish), 403);
                }

                return $query->delete();
            }

            $existingIds = $query->pluck('media_asset_id')->map(
                static fn (mixed $id): int => (int) $id,
            )->all();
            $newIds = array_values(array_diff($ids, $existingIds));

            if ($newIds === []) {
                return 0;
            }

            $now = now();

            return $connection->table('media_album_asset')->insertOrIgnore(array_map(
                static fn (int $assetId): array => [
                    'media_album_id' => $album->getKey(),
                    'media_asset_id' => $assetId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                $newIds,
            ));
        });

        if ($changed > 0) {
            $album->touch();
            $this->activity->record(
                $actor,
                $add ? AdminUserActivityType::MediaAlbumAssetsAdded : AdminUserActivityType::MediaAlbumAssetsRemoved,
                'media_album',
                $album->getKey(),
                ['affected_asset_count' => $changed],
            );
        }

        return $changed;
    }

    private function assertCanUpdate(AdminUser $actor): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::ContentMediaUpdate), 403);
    }
}
