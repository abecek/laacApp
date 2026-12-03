<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Content\ContentMediaHtmlNormalizer;
use App\Application\Content\MediaAssetEditor;
use App\Application\Content\MediaAssetUsageCatalog;
use App\Application\Content\StoreMediaAsset;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Content\ContentBodyFormat;
use App\Filament\Resources\ContentEntries\ContentEntryResource;
use App\Filament\Resources\MediaAssets\MediaAssetResource;
use App\Filament\Resources\MediaAssets\Pages\CreateMediaAsset;
use App\Filament\Resources\MediaAssets\Pages\EditMediaAsset;
use App\Filament\Resources\MediaAssets\Pages\ListMediaAssets;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Content\ContentEntry;
use App\Models\Content\MediaAsset;
use App\Models\ItemShop\ShopProduct;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('public');
    }

    public function test_media_permissions_are_separate_and_protect_the_library(): void
    {
        foreach ([
            AdminPermissionKey::ContentMediaView,
            AdminPermissionKey::ContentMediaUpload,
            AdminPermissionKey::ContentMediaUpdate,
            AdminPermissionKey::ContentMediaDelete,
        ] as $permission) {
            $this->assertDatabaseHas('admin_permissions', ['key' => $permission->value]);
        }

        $this->actingAs($this->adminWithPermissions([AdminPermissionKey::ContentView]), 'admin');
        $this->assertFalse(MediaAssetResource::canAccess());
        $this->assertFalse(MediaAssetResource::canCreate());

        $this->actingAs($this->adminWithPermissions([AdminPermissionKey::ContentMediaView]), 'admin');
        $this->assertTrue(MediaAssetResource::canAccess());
        $this->assertFalse(MediaAssetResource::canCreate());
    }

    public function test_filament_upload_creates_sanitized_original_and_thumbnail(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');

        Livewire::test(CreateMediaAsset::class)
            ->fillForm([
                'upload' => UploadedFile::fake()->image('world-map.png', 900, 600),
                'display_name' => 'World map',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $asset = MediaAsset::query()->with('variants')->sole();
        $this->assertSame('World map', $asset->display_name);
        $this->assertSame('public', $asset->disk);
        $this->assertSame('image/png', $asset->mime_type);
        $this->assertSame(900, $asset->width);
        $this->assertSame(600, $asset->height);
        $this->assertCount(1, $asset->variants);
        Storage::disk($asset->disk)->assertExists($asset->path);
        Storage::disk($asset->variants->sole()->disk)->assertExists($asset->variants->sole()->path);
    }

    public function test_edit_page_shows_asset_representations_and_linked_usages(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $asset = app(StoreMediaAsset::class)->store(
            $admin,
            UploadedFile::fake()->image('details.png', 900, 600),
            'Detailed image',
        );
        $entry = ContentEntry::factory()->create();
        $entry->translations()->where('locale', 'en')->firstOrFail()->update([
            'body' => '<img src="unused" data-id="'.$asset->uuid.'" alt="Used">',
            'body_format' => ContentBodyFormat::Html->value,
        ]);

        Livewire::test(EditMediaAsset::class, ['record' => $asset->getRouteKey()])
            ->assertSee('Full-size preview')
            ->assertSee('Asset details')
            ->assertSee('Representations')
            ->assertSee('Original')
            ->assertSee('Thumbnail')
            ->assertSee($asset->uuid)
            ->assertSee('Usages (1)')
            ->assertSee("news #{$entry->getKey()} (en)")
            ->assertSee(ContentEntryResource::getUrl('edit', ['record' => $entry]), false);
    }

    public function test_stable_uuid_keeps_content_independent_from_storage_location(): void
    {
        Storage::fake('remote-media');
        $admin = $this->superAdmin();
        $asset = app(StoreMediaAsset::class)->store(
            $admin,
            UploadedFile::fake()->image('portable.png', 320, 200),
        );
        $originalContents = Storage::disk($asset->disk)->get($asset->path);
        $remotePath = 'editorial/originals/portable.png';
        Storage::disk('remote-media')->put($remotePath, $originalContents);
        $asset->forceFill(['disk' => 'remote-media', 'path' => $remotePath])->save();

        $html = app(ContentMediaHtmlNormalizer::class)->normalize(
            '<p>Portable</p><img src="obsolete-url" data-id="'.$asset->uuid.'" alt="Portable">',
        );

        $this->assertStringContainsString('data-id="'.$asset->uuid.'"', $html);
        $this->assertStringContainsString(Storage::disk('remote-media')->url($remotePath), $html);
        $this->assertStringNotContainsString('obsolete-url', $html);
    }

    public function test_used_asset_cannot_be_deleted_and_retired_asset_is_purged_by_cleanup(): void
    {
        $admin = $this->superAdmin();
        $asset = app(StoreMediaAsset::class)->store(
            $admin,
            UploadedFile::fake()->image('used.png', 320, 200),
        );
        $entry = ContentEntry::factory()->create();
        $translation = $entry->translations()->where('locale', 'en')->firstOrFail();
        $translation->update([
            'body' => '<img src="unused" data-id="'.$asset->uuid.'" alt="Used">',
            'body_format' => ContentBodyFormat::Html->value,
        ]);
        $this->assertSame(1, app(MediaAssetUsageCatalog::class)->count($asset));

        try {
            app(MediaAssetEditor::class)->delete($admin, $asset);
            $this->fail('A referenced Media Library asset was deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('record', $exception->errors());
        }

        $translation->update(['body' => '<p>No image.</p>']);
        app(MediaAssetEditor::class)->delete($admin, $asset);
        $asset->forceFill(['deleted_at' => now()->subHours(2)])->save();
        config([
            'content.media.orphan_cleanup.enabled' => true,
            'content.media.orphan_cleanup.grace_seconds' => 3_600,
        ]);

        $this->assertSame(0, Artisan::call('content:media:cleanup'));
        $asset->refresh();
        $this->assertNotNull($asset->purged_at);
        Storage::disk($asset->disk)->assertMissing($asset->path);
    }

    public function test_table_delete_reports_used_asset_and_remains_usable_for_an_unnamed_asset(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $usedAsset = app(StoreMediaAsset::class)->store(
            $admin,
            UploadedFile::fake()->image('used-unnamed.png', 320, 200),
        );
        $unusedAsset = app(StoreMediaAsset::class)->store(
            $admin,
            UploadedFile::fake()->image('unused-unnamed.png', 320, 200),
        );
        $usageLabels = [];

        foreach (range(1, 4) as $index) {
            $entry = ContentEntry::factory()->create();
            $entry->translations()->where('locale', 'en')->firstOrFail()->update([
                'body' => '<img src="unused" data-id="'.$usedAsset->uuid.'" alt="Used '.$index.'">',
                'body_format' => ContentBodyFormat::Html->value,
            ]);
            $usageLabels[] = sprintf('%s #%d (en)', $entry->type->value, $entry->getKey());
        }

        $failureBody = sprintf(
            'This image is still used by saved content and cannot be deleted. '
            .'Usages: 4. First 3 usages: %s. 1 more not shown.',
            implode('; ', array_slice($usageLabels, 0, 3)),
        );

        $component = Livewire::test(ListMediaAssets::class)
            ->mountTableAction('delete', $usedAsset)
            ->callMountedTableAction()
            ->assertActionNotMounted()
            ->assertNotified(
                Notification::make()
                    ->danger()
                    ->title('Image could not be deleted')
                    ->body($failureBody)
                    ->persistent(),
            );

        $this->assertNull($usedAsset->fresh()?->deleted_at);

        $component
            ->mountTableAction('delete', $unusedAsset)
            ->callMountedTableAction()
            ->assertActionNotMounted();

        $this->assertNotNull($unusedAsset->fresh()?->deleted_at);
    }

    public function test_shop_product_graphics_are_protected_from_library_deletion_and_purge(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $asset = app(StoreMediaAsset::class)->store($admin, UploadedFile::fake()->image('shop-art.png'));
        $reference = ['media_asset' => $asset->uuid];
        $offers = [
            'offer-image' => ['type' => 'premium', 'definition' => ['days' => 1] + $reference],
            'parcel-image' => ['type' => 'item', 'definition' => [
                'items' => [['id' => 7618, 'count' => 1, 'name' => 'Potion'] + $reference],
            ]],
            'female-preview' => ['type' => 'outfit', 'definition' => [
                'female_look_type' => 150, 'male_look_type' => 146, 'shared_image' => false,
                'previews' => ['female' => $reference],
            ]],
            'male-preview' => ['type' => 'mount', 'definition' => [
                'id' => 7, 'shared_image' => false, 'previews' => ['male' => $reference],
            ]],
        ];
        foreach ($offers as $sku => $offer) {
            ShopProduct::query()->create($offer + [
                'sku' => $sku, 'name' => $sku, 'price' => 10, 'state' => 'disabled',
            ]);
        }

        $usages = app(MediaAssetUsageCatalog::class)->usages($asset);
        $labels = array_map(fn (string $sku): string => 'Shop product '.$sku, array_keys($offers));
        $this->assertSame($labels, array_column($usages, 'label'));

        Livewire::test(ListMediaAssets::class)
            ->mountTableAction('delete', $asset)->callMountedTableAction()
            ->assertNotified(Notification::make()->danger()->title('Image could not be deleted')
                ->body('This image is still used by saved content and cannot be deleted. '
                    .'Usages: 4. First 3 usages: Shop product offer-image; Shop product parcel-image; '
                    .'Shop product female-preview. 1 more not shown.')->persistent());
        $this->assertFalse($asset->refresh()->trashed());

        $asset->delete();
        $asset->forceFill(['deleted_at' => now()->subHours(2)])->save();
        config([
            'content.media.orphan_cleanup.enabled' => true,
            'content.media.orphan_cleanup.grace_seconds' => 3_600,
        ]);

        $this->assertSame(0, Artisan::call('content:media:cleanup'));
        $this->assertNull($asset->refresh()->purged_at);
        Storage::disk($asset->disk)->assertExists($asset->path);
    }

    public function test_upload_requires_dedicated_permission(): void
    {
        $admin = $this->adminWithPermissions([AdminPermissionKey::ContentMediaView]);

        try {
            app(StoreMediaAsset::class)->store(
                $admin,
                UploadedFile::fake()->image('forbidden.png'),
            );
            $this->fail('An administrator without media upload permission stored an image.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_disabled_cleanup_does_not_purge_a_retired_library_asset(): void
    {
        $admin = $this->superAdmin();
        $asset = app(StoreMediaAsset::class)->store(
            $admin,
            UploadedFile::fake()->image('retired.png'),
        );
        app(MediaAssetEditor::class)->delete($admin, $asset);
        $asset->forceFill(['deleted_at' => now()->subHours(2)])->save();
        config(['content.media.orphan_cleanup.enabled' => false]);

        $this->assertSame(0, Artisan::call('content:media:cleanup'));
        $asset->refresh();
        $this->assertNull($asset->purged_at);
        Storage::disk($asset->disk)->assertExists($asset->path);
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
            'key' => 'media-test-'.str()->random(8),
            'name' => 'Media test role',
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
