<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Content\MediaAssetEditor;
use App\Application\Content\MediaAssetUrlGenerator;
use App\Application\Settings\SettingsEditor;
use App\Domain\Auth\AdminRoleKey;
use App\Filament\Pages\ApplicationSettings;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\Content\MediaAsset;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class ThemeBrandingSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const string MAIN = 'PORTAL_CONTENT_APPEARANCE_MAIN_LOGO';

    private const string HARBOR = 'PORTAL_CONTENT_APPEARANCE_HARBOR_LOGO';

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'themes.public.active' => 'main',
            'themes.public.brand_name' => 'Example Portal',
            'settings.deployment.'.self::MAIN => false,
            'settings.deployment.'.self::HARBOR => false,
        ]);
        $this->seed(AdminRoleSeeder::class);
        $this->admin = AdminUser::factory()->create();
        $this->admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_themes_render_and_reset_independent_library_banners(): void
    {
        $main = $this->asset();
        $harbor = $this->asset(height: 400);
        $urls = app(MediaAssetUrlGenerator::class);
        $mainUrl = $urls->forAsset($main);
        $harborUrl = $urls->forAsset($harbor);
        $this->assertIsString($mainUrl);
        $this->assertIsString($harborUrl);

        $this->get('/')->assertOk()
            ->assertSeeInOrder(['laac-banner-header', 'laac-theme-banner-default', 'Example Portal', '</header>'], false);
        $settings = Livewire::test(ApplicationSettings::class)
            ->assertSee('Main logo')->assertSee('Harbor logo')
            ->assertSee('Choose from Media Library')
            ->assertSee('media-library-data-values-'.self::MAIN)
            ->assertSee('media-library-data-values-'.self::HARBOR)
            ->assertSee('form.values.'.self::HARBOR);
        $settings->set('data.values.'.self::MAIN, $main->uuid)
            ->set('data.values.'.self::HARBOR, $harbor->uuid)->call('save')->assertNotified('Settings saved');

        $this->get('/')->assertOk()
            ->assertSeeInOrder(['laac-banner-header', $mainUrl, 'Example Portal', '</header>'], false)
            ->assertSee('style="--laac-theme-banner-ratio: 1200 / 200"', false)
            ->assertDontSee($harborUrl)->assertDontSee('laac-theme-banner-default');
        config(['themes.public.active' => 'harbor']);
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['laac-banner-header', $harborUrl, 'Example Portal', '</header>', 'harbor-topbar'], false)
            ->assertSee('style="--laac-theme-banner-ratio: 1200 / 400"', false)
            ->assertDontSee($mainUrl);

        try {
            app(MediaAssetEditor::class)->delete($this->admin, $main);
            $this->fail('The Main banner should be protected while the theme is inactive.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('record', $exception->errors());
        }

        Livewire::test(ApplicationSettings::class)->set('data.values.'.self::HARBOR, null)
            ->call('save')->assertNotified('Settings saved');
        $this->get('/')->assertOk()->assertSee('laac-theme-banner-default')->assertDontSee($harborUrl);
        app(MediaAssetEditor::class)->delete($this->admin, $harbor);
        $this->assertSoftDeleted($harbor);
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

    public function test_invalid_or_private_images_cannot_be_saved_or_imported_as_banners(): void
    {
        $galleryOnly = $this->asset(galleryOnly: true);
        $retired = $this->asset();
        $retired->delete();
        $page = Livewire::test(ApplicationSettings::class);

        $invalid = [$galleryOnly->uuid, $retired->uuid, (string) Str::uuid(), 'https://example.test/banner.png'];
        foreach ($invalid as $value) {
            $page->set('data.values.'.self::MAIN, $value)
                ->call('save')->assertHasErrors(['data.values.'.self::MAIN]);
        }

        $this->expectException(ValidationException::class);
        app(SettingsEditor::class)->prepareImport($this->admin, [self::HARBOR => json_encode($galleryOnly->uuid, JSON_THROW_ON_ERROR)]);
    }

    private function asset(bool $galleryOnly = false, int $height = 200): MediaAsset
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
            'height' => $height,
            'checksum_sha256' => hash('sha256', $uuid),
            'gallery_only' => $galleryOnly,
        ])->save();

        return $asset;
    }
}
