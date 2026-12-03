<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Content\MediaAssetEditor;
use App\Application\Content\MediaAssetUrlGenerator;
use App\Application\Content\MediaAssetUsageCatalog;
use App\Application\Settings\SettingsEditor;
use App\Domain\Auth\AdminRoleKey;
use App\Filament\Pages\ApplicationSettings;
use App\Infrastructure\Release\LaacVersion;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\Content\MediaAsset;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class ThemeBrandingSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const string BANNER = 'PORTAL_CONTENT_APPEARANCE_MAIN_LOGO';

    private const string BACKGROUND = 'PORTAL_CONTENT_APPEARANCE_PAGE_BACKGROUND';

    private const string TITLE = 'PORTAL_CONTENT_APPEARANCE_HEADER_TITLE';

    private const string SHOW_TITLE = 'PORTAL_CONTENT_APPEARANCE_SHOW_HEADER_TITLE';

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'themes.public.active' => 'main',
            'themes.public.brand_name' => 'Example Portal',
            'settings.deployment.'.self::BANNER => false,
            'settings.deployment.'.self::BACKGROUND => false,
            'settings.deployment.'.self::SHOW_TITLE => false,
            'settings.deployment.'.self::TITLE => false,
        ]);
        $this->seed(AdminRoleSeeder::class);
        $this->admin = AdminUser::factory()->create();
        $this->admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_appearance_can_enable_and_disable_theme_preview_urls(): void
    {
        $field = 'PORTAL_CONTENT_APPEARANCE_THEME_PREVIEW_URLS_ENABLED';
        config(['settings.deployment.'.$field => false]);
        $this->get('/harbor/news')->assertNotFound();

        Livewire::test(ApplicationSettings::class)
            ->assertSee('Theme preview URLs')
            ->set('data.values.'.$field, true)
            ->call('save')->assertNotified('Settings saved');
        $this->get('/harbor/news')->assertOk()->assertSee('data-public-theme="harbor"', false);

        Livewire::test(ApplicationSettings::class)
            ->set('data.values.'.$field, false)
            ->call('save')->assertNotified('Settings saved');
        $this->get('/harbor/news')->assertNotFound();
    }

    public function test_appearance_can_hide_and_restore_the_version_in_both_public_footers(): void
    {
        $field = 'PORTAL_CONTENT_APPEARANCE_SHOW_FOOTER_VERSION';
        config(['settings.deployment.'.$field => false]);
        $version = app(LaacVersion::class)->current();
        $footerVersion = '<p class="laac-footer-version">'.$version.'</p>';

        Livewire::test(ApplicationSettings::class)
            ->assertSee('Show version in public footer')
            ->set('data.values.'.$field, false)
            ->call('save')->assertNotified('Settings saved');

        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->get('/')->assertOk()->assertDontSee('laac-footer-version', false);
        }
        $this->get('/admin/dashboard')->assertOk()->assertSee($version);

        Livewire::test(ApplicationSettings::class)
            ->set('data.values.'.$field, true)
            ->call('save')->assertNotified('Settings saved');

        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->get('/')->assertOk()->assertSee($footerVersion, false);
        }
    }

    public function test_themes_share_one_saved_banner_and_return_to_their_defaults(): void
    {
        $banner = $this->asset();
        $bannerUrl = app(MediaAssetUrlGenerator::class)->forAsset($banner);
        $this->assertIsString($bannerUrl);

        $this->get('/')->assertOk()
            ->assertSeeInOrder(['laac-banner-header', 'laac-theme-banner-default', 'Example Portal', '</header>'], false);
        Livewire::test(ApplicationSettings::class)
            ->assertSee('Header banner')
            ->assertSee('Choose from Media Library')
            ->assertSee('media-library-data-values-'.self::BANNER)
            ->assertSee('form.values.'.self::BANNER)
            ->set('data.values.'.self::BANNER, $banner->uuid)
            ->call('save')->assertNotified('Settings saved');

        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->get('/')->assertOk()
                ->assertSee('data-public-theme="'.$theme.'"', false)
                ->assertSeeInOrder(['laac-banner-header', $bannerUrl, 'Example Portal', '</header>'], false)
                ->assertSee('style="--laac-theme-banner-ratio: 1200 / 200"', false)
                ->assertDontSee('laac-theme-banner-default');
        }

        $this->assertStringContainsString($bannerUrl, Blade::render('<x-public.theme-banner theme="main" />'));

        try {
            app(MediaAssetEditor::class)->delete($this->admin, $banner);
            $this->fail('The shared banner should be protected from deletion.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('record', $exception->errors());
        }

        Livewire::test(ApplicationSettings::class)->set('data.values.'.self::BANNER, null)
            ->call('save')->assertNotified('Settings saved');

        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->get('/')->assertOk()->assertSee('laac-theme-banner-default')->assertDontSee($bannerUrl);
        }

        app(MediaAssetEditor::class)->delete($this->admin, $banner);
        $this->assertSoftDeleted($banner);
    }

    public function test_public_heading_uses_the_same_configured_application_name_fallback_in_both_themes(): void
    {
        config(['themes.public.brand_name' => '', 'app.name' => 'Application Label']);

        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->get('/')->assertOk()
                ->assertSeeInOrder(['laac-banner-header', 'laac-theme-banner-default', 'Application Label', '</header>'], false);
        }
    }

    public function test_header_title_is_updated_by_runtime_settings_for_both_themes(): void
    {
        Livewire::test(ApplicationSettings::class)
            ->assertSee('Header title')
            ->set('data.values.'.self::TITLE, 'Updated Portal')
            ->call('save')->assertNotified('Settings saved');

        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->get('/')->assertOk()
                ->assertSeeInOrder(['laac-brand-title', 'Updated Portal', '</header>'], false);
        }

        Livewire::test(ApplicationSettings::class)
            ->set('data.values.'.self::TITLE, null)
            ->call('save')->assertNotified('Settings saved');
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['laac-brand-title', 'Example Portal', '</header>'], false);
    }

    public function test_appearance_can_hide_header_titles_and_replace_the_page_background(): void
    {
        $background = $this->asset();
        $url = app(MediaAssetUrlGenerator::class)->forAsset($background);
        $this->assertIsString($url);

        $this->get('/')->assertOk()->assertSee('laac-brand-title', false);
        Livewire::test(ApplicationSettings::class)
            ->assertSee('Show header title')->assertSee('Page background')
            ->assertSee('media-library-data-values-'.self::BACKGROUND)
            ->set('data.values.'.self::SHOW_TITLE, false)
            ->set('data.values.'.self::BACKGROUND, $background->uuid)
            ->call('save')->assertNotified('Settings saved');

        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->get('/')->assertOk()
                ->assertSeeInOrder([
                    '<body', '--laac-page-background-image: url(&quot;'.$url.'&quot;)',
                    'laac-theme-banner-default', '<h1 class="sr-only">Example Portal</h1>',
                ], false)
                ->assertDontSee('laac-brand-title', false);
        }

        $usage = app(MediaAssetUsageCatalog::class);
        $this->assertSame(1, $usage->count($background));

        Livewire::test(ApplicationSettings::class)
            ->set('data.values.'.self::SHOW_TITLE, true)
            ->set('data.values.'.self::BACKGROUND, null)
            ->call('save')->assertNotified('Settings saved');
        $this->get('/')->assertOk()
            ->assertSee('laac-brand-title', false)
            ->assertDontSee('--laac-page-background-image:', false);
        $this->assertSame(0, $usage->count($background));
    }

    public function test_invalid_or_private_images_cannot_be_saved_or_imported_as_banners(): void
    {
        $galleryOnly = $this->asset(galleryOnly: true);
        $retired = $this->asset();
        $retired->delete();
        $page = Livewire::test(ApplicationSettings::class);

        $invalid = [$galleryOnly->uuid, $retired->uuid, (string) Str::uuid(), 'https://example.test/banner.png'];
        foreach ($invalid as $value) {
            $page->set('data.values.'.self::BANNER, $value)
                ->call('save')->assertHasErrors(['data.values.'.self::BANNER]);
        }

        $this->expectException(ValidationException::class);
        app(SettingsEditor::class)->prepareImport($this->admin, [self::BANNER => json_encode($galleryOnly->uuid, JSON_THROW_ON_ERROR)]);
    }

    private function asset(bool $galleryOnly = false): MediaAsset
    {
        $uuid = (string) Str::uuid();
        $asset = new MediaAsset;
        $asset->forceFill([
            'uuid' => $uuid,
            'display_name' => 'Test banner '.$uuid,
            'disk' => 'public',
            'path' => 'content/media/originals/'.$uuid.'.webp',
            'mime_type' => 'image/webp',
            'extension' => 'webp',
            'size_bytes' => 100,
            'width' => 1200,
            'height' => 200,
            'checksum_sha256' => hash('sha256', $uuid),
            'gallery_only' => $galleryOnly,
        ])->save();

        return $asset;
    }
}
