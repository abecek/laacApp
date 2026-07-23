<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Content\MediaAlbumEditor;
use App\Application\Content\StoreMediaAsset;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\MediaAlbums\MediaAlbumResource;
use App\Filament\Resources\MediaAlbums\Pages\CreateMediaAlbum;
use App\Filament\Resources\MediaAlbums\Pages\EditMediaAlbum;
use App\Filament\Resources\MediaAlbums\Pages\ListMediaAlbums;
use App\Filament\Resources\MediaAssets\Pages\CreateMediaAsset;
use App\Filament\Resources\MediaAssets\Pages\EditMediaAsset;
use App\Filament\Resources\MediaAssets\Pages\ListMediaAssets;
use App\Livewire\Admin\Content\MediaAlbumAssetManager;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MediaAlbumManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('public');
    }

    public function test_album_management_reuses_media_permissions(): void
    {
        $viewer = $this->adminWithPermissions([AdminPermissionKey::ContentMediaView]);
        $this->actingAs($viewer, 'admin');
        $this->assertTrue(MediaAlbumResource::canAccess());
        $this->assertFalse(MediaAlbumResource::canCreate());

        $editor = $this->adminWithPermissions([
            AdminPermissionKey::ContentMediaView,
            AdminPermissionKey::ContentMediaUpdate,
        ]);
        $this->actingAs($editor, 'admin');
        $this->assertTrue(MediaAlbumResource::canAccess());
        $this->assertTrue(MediaAlbumResource::canCreate());
    }

    public function test_album_can_be_created_renamed_and_deleted_without_deleting_assets(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $asset = $this->storeAsset($admin, 'kept.png', 'Kept asset');

        Livewire::test(CreateMediaAlbum::class)
            ->fillForm(['name' => 'Website'])
            ->call('create')
            ->assertHasNoFormErrors();
        $album = MediaAlbum::query()->sole();
        $album->assets()->attach($asset);

        Livewire::test(EditMediaAlbum::class, ['record' => $album->getRouteKey()])
            ->fillForm(['name' => 'Website graphics'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Website graphics', $album->fresh()?->name);

        Livewire::test(ListMediaAlbums::class)
            ->mountTableAction('delete', $album)
            ->callMountedTableAction();

        $this->assertDatabaseMissing('media_albums', ['id' => $album->getKey()]);
        $this->assertDatabaseHas('media_assets', ['id' => $asset->getKey(), 'deleted_at' => null]);
        Storage::disk($asset->disk)->assertExists($asset->path);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'activity_type' => AdminUserActivityType::MediaAlbumCreated->value,
            'target_id' => (string) $album->getKey(),
        ]);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'activity_type' => AdminUserActivityType::MediaAlbumRenamed->value,
            'target_id' => (string) $album->getKey(),
        ]);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'activity_type' => AdminUserActivityType::MediaAlbumDeleted->value,
            'target_id' => (string) $album->getKey(),
        ]);
    }

    public function test_albums_can_be_assigned_during_upload_and_asset_editing(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $first = MediaAlbum::query()->create(['name' => 'News']);
        $second = MediaAlbum::query()->create(['name' => 'Guides']);

        Livewire::test(CreateMediaAsset::class)
            ->fillForm([
                'upload' => UploadedFile::fake()->image('assigned.png'),
                'display_name' => 'Assigned image',
                'album_ids' => [$first->getKey(), $second->getKey()],
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $asset = MediaAsset::query()->sole();
        $this->assertEqualsCanonicalizing(
            [$first->getKey(), $second->getKey()],
            $asset->albums()->pluck('media_albums.id')->all(),
        );

        Livewire::test(EditMediaAsset::class, ['record' => $asset->getRouteKey()])
            ->assertFormSet(['album_ids' => [$first->getKey(), $second->getKey()]])
            ->fillForm(['display_name' => 'Refiled image', 'album_ids' => [$second->getKey()]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$second->getKey()], $asset->albums()->pluck('media_albums.id')->all());
        $event = $admin->activityEvents()
            ->where('activity_type', AdminUserActivityType::MediaAssetAlbumsSynced->value)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(['album_count' => 1], $event->context);
    }

    public function test_library_search_and_filters_cover_album_unfiled_type_and_upload_date(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $album = MediaAlbum::query()->create(['name' => 'Homepage']);
        Carbon::setTestNow('2026-07-10 12:00:00');
        $filed = $this->storeAsset($admin, 'hero.png', 'Summer hero');
        $filed->albums()->attach($album);
        Carbon::setTestNow('2026-07-20 12:00:00');
        $unfiled = $this->storeAsset($admin, 'other.jpg', 'Winter map');
        Carbon::setTestNow();

        Livewire::test(ListMediaAssets::class)
            ->searchTable('Summer')
            ->assertCanSeeTableRecords([$filed])
            ->assertCanNotSeeTableRecords([$unfiled]);

        Livewire::test(ListMediaAssets::class)
            ->filterTable('albums', (string) $album->getKey())
            ->assertCanSeeTableRecords([$filed])
            ->assertCanNotSeeTableRecords([$unfiled]);

        Livewire::test(ListMediaAssets::class)
            ->filterTable('albums', '__empty')
            ->assertCanSeeTableRecords([$unfiled])
            ->assertCanNotSeeTableRecords([$filed]);

        Livewire::test(ListMediaAssets::class)
            ->filterTable('mime_type', 'image/jpeg')
            ->assertCanSeeTableRecords([$unfiled])
            ->assertCanNotSeeTableRecords([$filed]);

        Livewire::test(ListMediaAssets::class)
            ->filterTable('created_at', ['created_from' => '2026-07-15', 'created_until' => '2026-07-25'])
            ->assertCanSeeTableRecords([$unfiled])
            ->assertCanNotSeeTableRecords([$filed]);
    }

    public function test_bulk_album_actions_are_idempotent_and_preserve_other_memberships(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $target = MediaAlbum::query()->create(['name' => 'Target']);
        $other = MediaAlbum::query()->create(['name' => 'Other']);
        $first = $this->storeAsset($admin, 'first.png', 'First');
        $second = $this->storeAsset($admin, 'second.png', 'Second');
        $first->albums()->attach([$target->getKey(), $other->getKey()]);
        $second->albums()->attach($other);

        Livewire::test(ListMediaAssets::class)
            ->callTableBulkAction('add_to_album', [$first, $second], ['album_id' => $target->getKey()]);
        $this->assertTrue($first->albums()->whereKey($target)->exists());
        $this->assertTrue($second->albums()->whereKey($target)->exists());
        $this->assertSame(2, $target->assets()->count());

        Livewire::test(ListMediaAssets::class)
            ->callTableBulkAction('remove_from_album', [$first, $second], ['album_id' => $other->getKey()]);
        $this->assertFalse($first->albums()->whereKey($other)->exists());
        $this->assertFalse($second->albums()->whereKey($other)->exists());
        $this->assertSame(2, $target->assets()->count());

        $added = $admin->activityEvents()
            ->where('activity_type', AdminUserActivityType::MediaAlbumAssetsAdded->value)
            ->firstOrFail();
        $removed = $admin->activityEvents()
            ->where('activity_type', AdminUserActivityType::MediaAlbumAssetsRemoved->value)
            ->firstOrFail();
        $this->assertSame(['affected_asset_count' => 1], $added->context);
        $this->assertSame(['affected_asset_count' => 2], $removed->context);
    }

    public function test_membership_changes_touch_album_and_asset_timestamps(): void
    {
        try {
            Carbon::setTestNow('2026-07-23 14:00:00');
            $admin = $this->superAdmin();
            $album = MediaAlbum::query()->create(['name' => 'Timestamped album']);
            $first = $this->storeAsset($admin, 'first-timestamp.png', 'First timestamp');
            $second = $this->storeAsset($admin, 'second-timestamp.png', 'Second timestamp');
            $albumTimestamp = $album->updated_at;
            $assetTimestamp = $second->updated_at;
            $editor = app(MediaAlbumEditor::class);

            Carbon::setTestNow('2026-07-23 14:01:00');
            $editor->addAssets($admin, $album, [(int) $first->getKey()]);
            $this->assertTrue($album->refresh()->updated_at->greaterThan($albumTimestamp));

            Carbon::setTestNow('2026-07-23 14:02:00');
            $editor->syncAsset($admin, $second, [(int) $album->getKey()]);
            $this->assertTrue($second->refresh()->updated_at->greaterThan($assetTimestamp));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_album_mutation_requires_media_update_permission(): void
    {
        $admin = $this->adminWithPermissions([AdminPermissionKey::ContentMediaView]);

        try {
            app(MediaAlbumEditor::class)->save($admin, null, ['name' => 'Forbidden']);
            $this->fail('An administrator without media update permission created an album.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_upload_permission_can_assign_an_existing_album_without_media_update(): void
    {
        $admin = $this->adminWithPermissions([AdminPermissionKey::ContentMediaUpload]);
        $album = MediaAlbum::query()->create(['name' => 'Existing album']);

        $asset = app(StoreMediaAsset::class)->store(
            $admin,
            UploadedFile::fake()->image('upload-only.png'),
            null,
            [$album->getKey()],
        );

        $this->assertTrue($asset->albums()->whereKey($album->getKey())->exists());
    }

    public function test_album_edit_asset_manager_renders_tiles_and_adds_or_removes_assets(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $album = MediaAlbum::query()->create(['name' => 'Tile manager']);
        $attached = $this->storeAsset($admin, 'attached.png', 'Attached image');
        $available = $this->storeAsset($admin, 'available.png', 'Available image');
        $unrelated = $this->storeAsset($admin, 'unrelated.png', 'Not a match');
        $unnamed = app(StoreMediaAsset::class)->store(
            $admin,
            UploadedFile::fake()->image('unnamed.png', 320, 200),
        );
        $album->assets()->attach($attached);

        $editPage = Livewire::test(EditMediaAlbum::class, ['record' => $album->getRouteKey()]);
        /** @phpstan-ignore-next-line Livewire adds this testing assertion through a macro. */
        $editPage->assertSeeLivewire(MediaAlbumAssetManager::class);

        $component = Livewire::test(MediaAlbumAssetManager::class, ['albumId' => $album->getKey()])
            ->assertSee('Attached images (1)')
            ->assertSee('Attached image')
            ->assertSee('Add images')
            ->assertSee('Image #'.$unnamed->getKey())
            ->set('search', 'Available')
            ->assertSee('Available image')
            ->assertDontSee('Not a match')
            ->call('addAsset', $available->getKey())
            ->assertSee('Image added to the album.');

        $this->assertTrue($album->assets()->whereKey($available->getKey())->exists());

        $component
            ->set('search', '')
            ->call('addAsset', $unnamed->getKey());
        $this->assertTrue($album->assets()->whereKey($unnamed->getKey())->exists());

        $component
            ->call('removeAsset', $attached->getKey())
            ->assertSee('Image removed from the album. The Media Library asset was not deleted.');

        $this->assertFalse($album->assets()->whereKey($attached->getKey())->exists());
        $this->assertDatabaseHas('media_assets', ['id' => $attached->getKey(), 'deleted_at' => null]);
        Storage::disk($attached->disk)->assertExists($attached->path);
        $this->assertDatabaseHas('media_assets', ['id' => $unrelated->getKey(), 'deleted_at' => null]);
    }

    public function test_album_asset_manager_is_read_only_without_media_update_permission(): void
    {
        $viewer = $this->adminWithPermissions([AdminPermissionKey::ContentMediaView]);
        $this->actingAs($viewer, 'admin');
        $album = MediaAlbum::query()->create(['name' => 'Read only']);
        $asset = MediaAsset::forceCreate([
            'uuid' => (string) str()->uuid(),
            'display_name' => 'Read-only image',
            'disk' => 'public',
            'path' => 'content/media/read-only.png',
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size_bytes' => 100,
            'width' => 10,
            'height' => 10,
            'checksum_sha256' => str_repeat('a', 64),
        ]);
        $album->assets()->attach($asset);

        Livewire::test(MediaAlbumAssetManager::class, ['albumId' => $album->getKey()])
            ->assertSee('Read-only image')
            ->assertDontSee('Add images')
            ->assertDontSee('Remove');
    }

    private function storeAsset(AdminUser $admin, string $filename, string $name): MediaAsset
    {
        return app(StoreMediaAsset::class)->store(
            $admin,
            UploadedFile::fake()->image($filename, 320, 200),
            $name,
        );
    }

    private function superAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );

        return $admin;
    }

    /** @param list<AdminPermissionKey> $permissions */
    private function adminWithPermissions(array $permissions): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'media-album-test-'.str()->random(8),
            'name' => 'Media album test role',
            'description' => null,
        ]);
        $role->permissions()->attach(
            AdminPermission::query()
                ->whereIn('key', array_map(
                    fn (AdminPermissionKey $permission): string => $permission->value,
                    $permissions,
                ))
                ->pluck('id')
                ->all(),
        );
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role);

        return $admin;
    }
}
