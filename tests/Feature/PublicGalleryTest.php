<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Content\GalleryPublication;
use App\Application\Content\MediaAlbumEditor;
use App\Application\Content\MediaAssetPickerCatalog;
use App\Application\Content\MediaAssetUrlGenerator;
use App\Application\Content\StoreMediaAsset;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Content\NavigationAudience;
use App\Domain\Content\NavigationLinkType;
use App\Filament\Resources\MediaAlbums\Pages\EditMediaAlbum;
use App\Infrastructure\Content\GallerySeoPageProvider;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use App\Models\Content\NavigationMenu;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PublicGalleryTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config()->set([
            'gallery.enabled' => false, 'gallery.sidebar_enabled' => false, 'content.media.enabled' => true,
        ]);
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(AdminRoleSeeder::class);
        $this->admin = AdminUser::factory()->create();
        $this->admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );
    }

    public function test_gallery_controls_page_navigation_sidebar_seo_and_direct_image_access(): void
    {
        $album = MediaAlbum::query()->create(['name' => 'Internal name']);
        $asset = $this->privateImage($album, 'first');
        $second = $this->privateImage($album, 'second');
        $path = "/gallery/server-screenshots/images/{$asset->uuid}/thumbnail";
        $publication = app(GalleryPublication::class);
        $draft = $this->data($asset, $second);
        $publication->save($this->admin, $album, $draft);
        $menu = NavigationMenu::query()->where('key', 'topbar')->sole();
        $link = $menu->items()->create([
            'key' => 'topbar.gallery', 'link_type' => NavigationLinkType::SystemRoute,
            'route_name' => 'gallery.index', 'audience' => NavigationAudience::Everyone, 'is_active' => true,
        ]);
        $link->translations()->create(['locale' => 'en', 'label' => 'Gallery shortcut']);

        $this->assertTrue($asset->gallery_only);
        Storage::disk('local')->assertExists($asset->path);
        Storage::disk('public')->assertMissing($asset->path);
        $this->assertNull(app(MediaAssetUrlGenerator::class)->forIdentifier($asset->uuid));
        $this->assertSame([], app(MediaAssetPickerCatalog::class)->search()['items']);
        $this->get('/')->assertOk()->assertDontSee('Gallery shortcut');
        $this->get('/gallery')->assertNotFound();
        $this->get($path)->assertNotFound();
        $this->assertSame([], iterator_to_array(app(GallerySeoPageProvider::class)->indexablePages()));

        config()->set(['gallery.enabled' => true, 'gallery.sidebar_enabled' => true]);
        $home = $this->get('/')->assertOk()->assertSee('Gallery shortcut')
            ->assertSeeInOrder([
                '<main', 'Latest News', 'order-last min-w-0 lg:hidden', 'data-gallery-sidebar',
                'No albums are available yet.', 'Server Rules', 'data-gallery-sidebar',
            ], false)
            ->assertDontSee('data-gallery-slide', false)->getContent();
        $this->assertIsString($home);
        $this->assertSame(2, substr_count($home, 'data-gallery-sidebar'));
        config()->set('themes.public.active', 'harbor');
        $harbor = $this->get('/')->assertOk()->assertSee('laac-gallery-preview-empty')
            ->assertDontSee('data-gallery-slide', false)->getContent();
        $this->assertSame(1, substr_count((string) $harbor, 'data-gallery-sidebar'));
        config()->set('themes.public.active', 'main');
        $this->get('/gallery')->assertOk()->assertSee('No albums are available yet.');
        $this->get('/gallery/server-screenshots')->assertNotFound();
        $this->get($path)->assertNotFound();

        $published = [...$draft, 'gallery_published' => true, 'gallery_cover_asset_id' => $second->id, 'show_in_sidebar' => false];
        $publication->save($this->admin, $album, $published);
        config()->set('gallery.sidebar_autoplay_seconds', 7);
        $this->get('/')->assertOk()->assertSeeInOrder([
            'data-gallery-autoplay-seconds="7"', 'data-gallery-slide', 'href="https://laac.test/gallery/server-screenshots"',
            'data-gallery-photo data-gallery-original="https://laac.test'.str_replace('/thumbnail', '/original', $path).'"', $path,
            'data-gallery-slide', "images/{$second->uuid}/thumbnail",
            'data-gallery-step="-1"', 'data-gallery-step="1"', 'data-gallery-viewer',
        ], false);
        config()->set('themes.public.active', 'harbor');
        $harbor = $this->get('/')->assertOk()->assertSeeInOrder(['Latest News', 'data-gallery-sidebar', $path], false)
            ->assertSee('data-gallery-viewer', false)->assertDontSee('laac-gallery-preview-empty')->getContent();
        $this->assertSame(1, substr_count((string) $harbor, 'data-gallery-sidebar'));
        $this->get('/pl')->assertOk()->assertSee('data-gallery-sidebar', false);
        $this->get('/pl/news')->assertOk()->assertDontSee('data-gallery-sidebar', false);
        $this->get('/pl/gallery')->assertOk()->assertSee('Zrzuty ekranu')->assertDontSee('data-gallery-sidebar', false);
        $this->get('/pl/gallery/server-screenshots')->assertOk()
            ->assertSee('data-gallery-viewer', false)->assertDontSee('data-gallery-sidebar', false);

        config()->set('themes.public.active', 'main');
        config()->set('gallery.sidebar_autoplay_seconds', 0);
        $this->get('/')->assertOk()->assertSee('data-gallery-autoplay-seconds="0"', false);
        $this->get('/gallery')->assertOk()->assertSee('Screenshots')
            ->assertSee("images/{$second->uuid}/thumbnail", false)
            ->assertDontSee('src="https://laac.test/gallery/server-screenshots/images/'.$second->uuid.'/original"', false);
        $this->get('/pl/gallery/server-screenshots')->assertOk()
            ->assertSee('Zrzuty ekranu')->assertSee('alt="City"', false)->assertDontSee('Widok miasta')
            ->assertSee('data-gallery-viewer', false)->assertSee('data-gallery-sidebar', false)
            ->assertSeeInOrder(['>Zrzuty ekranu</h1>', 'data-public-back-link', 'href="https://laac.test/pl/gallery"'], false);
        $returnTo = route('gallery.index', ['page' => 2]);
        $this->get('/gallery/server-screenshots', ['referer' => $returnTo])->assertOk()
            ->assertSeeInOrder(['>Screenshots</h1>', 'data-public-back-link', 'href="'.$returnTo.'">Back</a>'], false);
        $this->get($path)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $another = MediaAlbum::query()->create(['name' => 'Another album']);
        $another->assets()->attach([$asset->id, $second->id]);
        $otherData = [...$published, 'gallery_slug' => 'another-album', 'show_in_sidebar' => false];
        $otherData['photos'][0]['is_published'] = false;
        $publication->save($this->admin, $another, $otherData);
        $this->get('/gallery')->assertOk()->assertSee("/gallery/another-album/images/{$second->uuid}/thumbnail", false)
            ->assertSee("/gallery/server-screenshots/images/{$second->uuid}/thumbnail", false);
        $this->get('/gallery/another-album')->assertOk();
        $this->get("/gallery/another-album/images/{$asset->uuid}/thumbnail")->assertNotFound();
        $urls = array_column(iterator_to_array(app(GallerySeoPageProvider::class)->indexablePages()), 'canonicalUrl');
        $this->assertContains('https://laac.test/pl/gallery/server-screenshots', $urls);
        $this->assertNotContains('https://laac.test/br/gallery/server-screenshots', $urls);

        $published['photos'][0]['is_published'] = false;
        $publication->save($this->admin, $album, $published);
        $this->get($path)->assertNotFound();
        $this->get('/')->assertOk()->assertSee('data-gallery-slide', false)
            ->assertSee('data-gallery-viewer', false)->assertDontSee('data-gallery-step', false)->assertDontSee($path, false);
        config()->set('gallery.sidebar_enabled', false);
        $this->get('/gallery/server-screenshots')->assertOk()->assertDontSee('data-gallery-sidebar', false);
        config()->set('gallery.enabled', false);
        $this->get('/')->assertOk()->assertDontSee('href="https://laac.test/gallery"', false)
            ->assertDontSee('Gallery shortcut');
        $this->get('/pl/gallery/server-screenshots')->assertNotFound();
        $this->get("/gallery/server-screenshots/images/{$second->uuid}/original")->assertNotFound();
    }

    public function test_album_admin_can_save_gallery_settings_and_preview_a_draft(): void
    {
        $album = MediaAlbum::query()->create(['name' => 'Draft album']);
        $asset = $this->privateImage($album, 'draft');
        $second = $this->privateImage($album, 'draft second');
        $image = route('admin.gallery.asset', ['asset' => $asset->uuid, 'variant' => 'thumbnail']);
        $this->get($image)->assertRedirect();
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->withoutExceptionHandling();

        $data = $this->data($asset, $second);
        $data['photos'][0]['media_asset_id'] = null;
        $data['photos'][0]['alt'] = ['default' => ''];
        $data['photos'][1]['alt'] = ['default' => 'Custom description'];
        $component = Livewire::test(EditMediaAlbum::class, ['record' => $album->id])
            ->mountAction('galleryPublication')->setActionData($data);
        $photoState = $component->get('mountedActions.0.data.photos');
        $this->assertIsArray($photoState);
        $field = 'mountedActions.0.data.photos.'.array_key_first($photoState);
        $component->set($field.'.media_asset_id', $asset->id)
            ->assertSet($field.'.alt.default', 'draft')
            ->set($field.'.alt.default', '')->callMountedAction()->assertHasNoActionErrors()
            ->assertNotified('Gallery settings saved');
        $this->assertSame(['default' => 'draft'], $album->galleryPhotos()
            ->where('media_asset_id', $asset->id)->sole()->alt);
        $this->assertSame(['default' => 'Custom description'], $album->galleryPhotos()
            ->where('media_asset_id', $second->id)->sole()->alt);
        $this->get(route('admin.gallery.album', ['album' => $album->id]))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('Private gallery preview')
            ->assertSee($image, false);
        $this->get($image)->assertOk();
    }

    public function test_sidebar_selects_one_published_album_from_the_selected_albums(): void
    {
        config()->set(['gallery.enabled' => true, 'gallery.sidebar_enabled' => true]);
        $first = MediaAlbum::query()->create(['name' => 'First']);
        $second = MediaAlbum::query()->create(['name' => 'Second']);
        $asset = $this->privateImage($first, 'first');
        $otherAsset = $this->privateImage($first, 'second');
        $second->assets()->attach([$asset->id, $otherAsset->id]);
        $publication = app(GalleryPublication::class);
        $firstData = [...$this->data($asset, $otherAsset), 'gallery_slug' => 'first-album', 'gallery_published' => true];
        $secondData = [...$firstData, 'gallery_slug' => 'second-album', 'gallery_order' => 1];
        $publication->save($this->admin, $first, $firstData);
        $publication->save($this->admin, $second, $secondData);
        unset($firstData['show_in_sidebar']);
        $publication->save($this->admin, $first, $firstData);

        $this->assertTrue($first->refresh()->gallery_in_sidebar);
        $this->assertTrue($second->refresh()->gallery_in_sidebar);
        $firstImage = "/gallery/first-album/images/{$asset->uuid}/thumbnail";
        $secondImage = "/gallery/second-album/images/{$asset->uuid}/thumbnail";
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertIsString($home);
        $this->assertNotSame(str_contains($home, $firstImage), str_contains($home, $secondImage));

        $publication->save($this->admin, $first, [...$firstData, 'show_in_sidebar' => false]);
        $this->get('/')->assertOk()->assertSee($secondImage, false)->assertDontSee($firstImage, false);

        $publication->save($this->admin, $second, [...$secondData, 'gallery_published' => false]);
        $this->assertTrue($second->refresh()->gallery_in_sidebar);
        $this->get('/')->assertOk()->assertSee($firstImage, false)->assertDontSee($secondImage, false);
    }

    public function test_media_edit_permission_cannot_publish_or_remove_a_published_gallery_photo(): void
    {
        $album = MediaAlbum::query()->create(['name' => 'Protected album']);
        $asset = $this->privateImage($album, 'protected');
        $second = $this->privateImage($album, 'second');
        $data = [...$this->data($asset, $second), 'gallery_published' => true];
        app(GalleryPublication::class)->save($this->admin, $album, $data);
        $editor = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'gallery-media-editor', 'name' => 'Media editor']);
        $role->permissions()->attach(AdminPermission::query()->whereIn('key', [
            AdminPermissionKey::AdminAccess->value,
            AdminPermissionKey::ContentMediaView->value,
            AdminPermissionKey::ContentMediaUpdate->value,
        ])->pluck('id'));
        $editor->roles()->attach($role);

        $preview = route('admin.gallery.album', ['album' => $album->id]);
        $this->actingAs($editor, 'admin')->get($preview)->assertForbidden();
        try {
            app(MediaAlbumEditor::class)->removeAssets($editor, $album, [$asset->id]);
            $this->fail('The media editor could remove a published gallery photo.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertTrue($album->galleryPhotos()->where('media_asset_id', $asset->id)->exists());
    }

    private function privateImage(MediaAlbum $album, string $name): MediaAsset
    {
        return app(StoreMediaAsset::class)->store(
            $this->admin,
            UploadedFile::fake()->image('screenshot.jpg', 200, 120),
            $name,
            [$album->id],
            galleryOnly: true,
        );
    }

    private function data(MediaAsset $first, MediaAsset $second): array
    {
        return [
            'gallery_slug' => 'server-screenshots', 'gallery_published' => false, 'gallery_order' => 0,
            'show_in_sidebar' => true,
            'gallery_translations' => ['en' => ['title' => 'Screenshots'], 'pl' => ['title' => 'Zrzuty ekranu']],
            'photos' => [
                [
                    'media_asset_id' => $first->id,
                    'is_published' => true,
                    'alt' => ['en' => 'City', 'pl' => 'Widok miasta'],
                ],
                ['media_asset_id' => $second->id, 'is_published' => true, 'alt' => ['en' => 'Forest']],
            ],
        ];
    }
}
