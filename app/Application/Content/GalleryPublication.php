<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Content\MediaAlbum;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class GalleryPublication
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
        private PublicLocaleRegistry $locales,
        private Factory $validator,
    ) {}

    /** Save publication metadata and the ordered photo selection together. */
    public function save(AdminUser $actor, MediaAlbum $album, array $input): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::GalleryPublish)
            && $this->permissions->can($actor, AdminPermissionKey::ContentMediaView), 403);
        $data = $this->validate($album, $input);
        $photos = array_values($data['photos'] ?? []);
        $visible = array_column(array_filter($photos, fn (array $photo): bool => (bool) $photo['is_published']),
            'media_asset_id');
        $cover = $this->cover($data, $visible);
        try {
            DB::connection('app')->transaction(function () use (
                $actor, $album, $data, $photos, $visible, $cover,
            ): void {
                $record = MediaAlbum::query()->lockForUpdate()->findOrFail($album->id);
                $this->savePhotos($record, $photos);
                $record->forceFill([
                    'gallery_slug' => $data['gallery_slug'] ?? null,
                    'gallery_published' => (bool) $data['gallery_published'],
                    'gallery_in_sidebar' => (bool) ($data['show_in_sidebar'] ?? $record->gallery_in_sidebar),
                    'gallery_order' => $data['gallery_order'],
                    'gallery_cover_asset_id' => $cover,
                    'gallery_translations' => $data['gallery_translations'] ?? [],
                ])->save();
                $this->activity->record(
                    $actor,
                    AdminUserActivityType::GalleryAlbumUpdated,
                    'media_album',
                    $record->id,
                    [
                        'changed_fields' => [...array_keys($record->getChanges()), 'photos'],
                        'affected_asset_count' => count($visible),
                        'result' => $record->gallery_published ? 'published' : 'draft',
                    ],
                );
                $this->recordSidebarChange($actor, $record);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['gallery_slug' => 'This gallery slug is already in use.']);
        }
    }

    /** Require an accessible cover and at least one published photo in a public album. */
    private function cover(array $data, array $visible): ?int
    {
        $cover = isset($data['gallery_cover_asset_id']) ? (int) $data['gallery_cover_asset_id'] : null;
        if ($cover !== null && ! in_array($cover, array_map(intval(...), $visible), true)) {
            throw ValidationException::withMessages(['gallery_cover_asset_id' => 'Choose a published photo as cover.']);
        }
        if ($data['gallery_published'] && $visible === []) {
            throw ValidationException::withMessages(['photos' => 'Choose at least one published photo.']);
        }

        return $cover;
    }

    private function recordSidebarChange(AdminUser $actor, MediaAlbum $album): void
    {
        if ($album->wasChanged('gallery_in_sidebar')) {
            $this->activity->record($actor, AdminUserActivityType::GallerySidebarUpdated, 'media_album', $album->id, [
                'result' => $album->gallery_in_sidebar ? 'selected' : 'cleared',
            ]);
        }
    }

    /** Check that requested images are active members with a thumbnail, then persist their order. */
    private function savePhotos(MediaAlbum $album, array $photos): void
    {
        $ids = array_map(intval(...), array_column($photos, 'media_asset_id'));
        $database = DB::connection('app');
        $memberships = $database->table('media_album_asset')->where('media_album_id', $album->id)
            ->whereIn('media_asset_id', $ids)->lockForUpdate()->pluck('media_asset_id')->all();
        $eligible = $album->assets()->whereIn('media_assets.id', $memberships)->whereNull('purged_at')
            ->whereHas('variants', fn ($variant) => $variant->where('key', 'thumbnail'))->get()->keyBy('id');
        if ($eligible->count() !== count($ids)) {
            throw ValidationException::withMessages(['photos' => 'Select active images from this album.']);
        }

        $album->galleryPhotos()->whereNotIn('media_asset_id', $ids)->delete();
        $defaultLocale = $this->locales->default();
        foreach ($photos as $order => $photo) {
            $assetId = (int) $photo['media_asset_id'];
            $entry = $album->galleryPhotos()->firstOrNew(['media_asset_id' => $assetId]);
            $entry->setRelation('asset', $eligible->get($assetId));
            $entry->fill([
                'is_published' => (bool) $photo['is_published'], 'sort_order' => $order, 'alt' => $photo['alt'] ?? [],
            ]);
            $entry->alt = ['default' => $entry->getAltText($defaultLocale)];
            $entry->save();
        }
    }

    private function validate(MediaAlbum $album, array $input): array
    {
        $default = $this->locales->default();
        $rules = [
            'gallery_published' => ['required', 'boolean'],
            'gallery_slug' => ['nullable', 'required_if:gallery_published,true', 'string', 'max:120',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', Rule::unique('app.media_albums')->ignore($album->id)],
            'gallery_order' => ['required', 'integer', 'between:0,2147483647'],
            'gallery_cover_asset_id' => ['nullable', 'integer', 'min:1'],
            'show_in_sidebar' => ['boolean'],
            'gallery_translations' => ['array:'.implode(',', $this->locales->codes())],
            'photos' => ['array', 'max:500'],
            'photos.*' => ['array:media_asset_id,is_published,alt'],
            'photos.*.media_asset_id' => ['required', 'integer', 'min:1', 'distinct'],
            'photos.*.is_published' => ['required', 'boolean'],
            'photos.*.alt' => ['array:default,'.implode(',', $this->locales->codes())],
            'photos.*.alt.default' => ['nullable', 'string', 'max:255'],
        ];
        foreach ($this->locales->codes() as $locale) {
            $rules["gallery_translations.$locale"] = ['array:title,description'];
            $rules["gallery_translations.$locale.title"] = ['nullable', 'string', 'max:255'];
            $rules["gallery_translations.$locale.description"] = ['nullable', 'string', 'max:2000'];
            $rules["photos.*.alt.$locale"] = ['nullable', 'string', 'max:255'];
        }
        $rules["gallery_translations.$default.title"][] = 'required_if:gallery_published,true';

        return $this->validator->make($input, $rules)->validate();
    }
}
