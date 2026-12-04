<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Content\ContentPublicConfiguration;
use App\Application\Content\GenerateSitemap;
use App\Application\Settings\PrepareDeploymentEnvironment;
use App\Application\Settings\SettingCipher;
use App\Application\Settings\SettingsCsv;
use App\Application\Settings\SettingsDefinitions;
use App\Application\Settings\SettingsEditor;
use App\Application\Settings\SettingsOptions;
use App\Application\Settings\SettingsSnapshot;
use App\Application\Support\SupportConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Content\SeoPageSource;
use App\Filament\Pages\ApplicationSettings;
use App\Infrastructure\Settings\SettingsStore;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Content\ContentEntry;
use App\Models\Content\SeoPage;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\SeoPageSeeder;
use Dotenv\Dotenv;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ApplicationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config()->set('settings.encryption_key', app(SettingCipher::class)->newKey());
        $this->seed(AdminRoleSeeder::class);
        $this->admin = AdminUser::factory()->create();
        $this->admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );
    }

    public function test_changelog_visibility_saved_in_filament_refreshes_the_sitemap_and_keeps_private_preview(): void
    {
        $key = ContentPublicConfiguration::CHANGELOG_SETTING;
        $directory = sys_get_temp_dir().'/laac-changelog-sitemap-'.bin2hex(random_bytes(8));
        File::makeDirectory($directory, 0700);
        $sitemapPath = $directory.'/sitemap.xml';

        try {
            config([
                'content.sitemap.enabled' => true,
                'content.sitemap.output_path' => $sitemapPath,
                'settings.deployment.'.$key => false,
            ]);
            $this->seed(SeoPageSeeder::class);
            $entry = ContentEntry::factory()->changelog()->published()->create(['slug' => 'release-notes']);
            $page = SeoPage::query()->create([
                'key' => 'public.manual-release-notes',
                'source' => SeoPageSource::Manual,
                'path' => '/changelog/manual-release-notes',
                'is_active' => true,
                'is_indexable' => true,
            ]);
            $page->translations()->create(['locale' => 'en', 'seo_title' => 'Manual release notes']);

            app(GenerateSitemap::class)->generate();
            $this->assertStringContainsString('/pl/changelog', File::get($sitemapPath));
            $this->assertStringContainsString('/changelog/release-notes', File::get($sitemapPath));
            $this->assertStringContainsString('/changelog/manual-release-notes', File::get($sitemapPath));

            $this->actingAs($this->admin, 'admin');
            Filament::setCurrentPanel(Filament::getPanel('admin'));
            $settings = Livewire::test(ApplicationSettings::class)->assertSee('Public Changelog');
            $settings->set('data.values.'.$key, false)->call('save')->assertNotified('Settings saved');

            $this->get('/changelog/release-notes')->assertNotFound();
            $this->assertStringNotContainsString('/changelog', File::get($sitemapPath));
            $this->assertStringContainsString('/news', File::get($sitemapPath));

            $preview = URL::temporarySignedRoute('admin.content.preview', now()->addMinutes(10), [
                'entry' => $entry->getKey(), 'locale' => 'en',
            ]);
            $this->get($preview)->assertOk()->assertSee($entry->title)->assertHeader('X-Robots-Tag', 'noindex, nofollow');

            $settings->set('data.values.'.$key, true)->call('save')->assertNotified('Settings saved');
            $this->get('/changelog/release-notes')->assertOk()->assertSee($entry->title);
            $this->assertStringContainsString('/changelog/release-notes', File::get($sitemapPath));
            $this->assertStringContainsString('/br/changelog', File::get($sitemapPath));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_environment_catalog_covers_the_example_assignments(): void
    {
        $example = file_get_contents(base_path('.env.example'));
        $this->assertIsString($example);
        preg_match_all('/^(?:# )?([A-Z][A-Z0-9_]*)=/m', $example, $matches);
        $names = array_map(fn ($definition): string => $definition->envKey(), SettingsDefinitions::all());
        $names[] = 'SESSION_LIFETIME_TIME';
        $names[] = 'SESSION_EXPIRE_ON_CLOSE';
        $this->assertSame([], array_values(array_diff($matches[1], $names)));

        $key = SettingsDefinitions::all()['DEPLOYMENT_APPLICATION_SETTINGS_ENCRYPTION_KEY'];
        $this->assertTrue($key->readOnly);
        $this->assertTrue($key->isSecret());
        $this->assertFalse(app(SettingsEditor::class)->canEdit($this->admin, $key));
    }

    public function test_deployment_and_runtime_fields_share_feature_sections_with_their_existing_permissions(): void
    {
        $definitions = SettingsDefinitions::all();
        $actor = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'deployment-editor', 'name' => 'Deployment editor']);
        $role->permissions()->attach(AdminPermission::query()->whereIn('key', [
            AdminPermissionKey::SettingsView->value,
            AdminPermissionKey::SettingsUpdate->value,
            AdminPermissionKey::SettingsDeployment->value,
        ])->pluck('id'));
        $actor->roles()->attach($role);
        $editor = app(SettingsEditor::class);

        $turnstileUrl = $definitions['DEPLOYMENT_REQUEST_SECURITY_TURNSTILE_VERIFY_URL'];
        $turnstileHostnames = $definitions['INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES'];
        $this->assertSame('Integrations', $turnstileUrl->section);
        $this->assertSame('Turnstile', $turnstileUrl->group);
        $this->assertSame($turnstileUrl->group, $turnstileHostnames->group);
        $this->assertTrue($editor->canEdit($actor, $turnstileUrl));
        $this->assertFalse($editor->canEdit($actor, $turnstileHostnames));

        $schedule = $definitions['INTEGRATIONS_ADVANCED_BRIDGE_METRICS_SCHEDULE'];
        $this->assertSame('Game bridge', $schedule->group);
        $this->assertFalse($editor->canEdit($actor, $schedule));

        $groupsByEnvKey = [];
        foreach ($definitions as $definition) {
            $groupsByEnvKey[$definition->envKey()] = [$definition->section, $definition->group];
        }
        $this->assertSame(['Support', 'Attachments'], $groupsByEnvKey['SUPPORT_TICKET_ATTACHMENT_DISK']);
        $this->assertSame(
            ['Support', 'Attachment retention'],
            $groupsByEnvKey['SUPPORT_TICKET_ATTACHMENT_RETENTION_ARCHIVE_DIRECTORY'],
        );
    }

    public function test_choices_use_the_proposed_values_and_keep_raw_csv_storage(): void
    {
        $editor = app(SettingsEditor::class);
        $locales = 'DEPLOYMENT_ROUTING_PUBLIC_LOCALES';
        $default = 'DEPLOYMENT_ROUTING_PUBLIC_DEFAULT_LOCALE';
        $fallback = 'DEPLOYMENT_ROUTING_PUBLIC_FALLBACK_LOCALE';
        $duration = 'GUILDS_WARS_WARS_DEFAULT_DURATION_TIME';
        $durations = 'GUILDS_WARS_WARS_ALLOWED_DURATIONS_TIME';
        $logLevel = 'DEPLOYMENT_LOGGING_SUPPORT_LEVEL';
        $input = [
            $locales => ['action' => 'override', 'value' => ['pl', 'br']],
            $default => ['action' => 'override', 'value' => 'br'],
            $fallback => ['action' => 'override', 'value' => 'pl'],
            $duration => ['action' => 'override', 'value' => '2'],
            $durations => ['action' => 'override', 'value' => '48h, 3d'],
            $logLevel => ['action' => 'override', 'value' => 'notice'],
            'DEPLOYMENT_LOGGING_DEFAULT_CHANNEL' => ['action' => 'override', 'value' => 'null'],
        ];
        $plan = $editor->prepare($this->admin, $input);
        $this->assertSame('"pl,br"', $plan->changes[$locales]);
        $this->assertSame('2', $plan->changes[$duration]);
        $this->assertSame('"notice"', $plan->changes[$logLevel]);
        $editor->apply($this->admin, $plan, confirmed: true);

        $candidate = Dotenv::parse($this->preparedEnvironmentCandidate("PUBLIC_LOCALES=en,pl,br\n"));
        $this->assertSame('pl,br', $candidate['PUBLIC_LOCALES']);
        $this->assertSame('notice', $candidate['SUPPORT_OPERATIONS_LOG_LEVEL']);
        $this->assertSame("'null'", $candidate['LOG_CHANNEL']);

        $stream = $this->csvStream();
        fputcsv($stream, SettingsCsv::HEADER, escape: '');
        fputcsv($stream, [$locales, '"pl"'], escape: '');
        rewind($stream);
        try {
            app(SettingsCsv::class)->preview($this->admin, $stream);
            $this->fail('A CSV that removes the selected language must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Choose an option available', $exception->errors()['file'][0]);
        } finally {
            fclose($stream);
        }

        $this->expectException(ValidationException::class);
        $editor->prepareImport($this->admin, [$logLevel => '"typo"']);
    }

    public function test_recovery_key_options_come_from_a_saved_ring_and_require_an_id_before_deployment(): void
    {
        $keys = SettingsOptions::RECOVERY_KEYS;
        $id = SettingsOptions::RECOVERY_ID;
        config()->set(['settings.deployment.'.$keys => false, 'settings.deployment.'.$id => false]);
        $ring = 'next:base64:'.base64_encode(str_repeat('k', 32));
        $editor = app(SettingsEditor::class);
        $plan = $editor->prepare($this->admin, [$keys => ['action' => 'override', 'value' => $ring]]);
        $editor->apply($this->admin, $plan, confirmed: true);

        try {
            app(PrepareDeploymentEnvironment::class)->render('');
            $this->fail('The deployment needs a current key ID before applying a key ring.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($id, $exception->errors());
        }

        $plan = $editor->prepare($this->admin, [$id => ['action' => 'override', 'value' => 'next']]);
        $editor->apply($this->admin, $plan, confirmed: true);
        $candidate = Dotenv::parse($this->preparedEnvironmentCandidate(''));
        $this->assertSame('next', $candidate['ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID']);
        $this->assertSame($ring, $candidate['ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS']);
    }

    public function test_dependent_selects_update_from_other_fields_in_the_form(): void
    {
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(ApplicationSettings::class)
            ->set('data.values.DEPLOYMENT_ROUTING_PUBLIC_LOCALES', ['pl', 'br'])
            ->set('data.values.DEPLOYMENT_GAME_DATABASE_GAME_DRIVER', 'tfs');
        $instance = $page->instance();
        $this->assertInstanceOf(ApplicationSettings::class, $instance);
        $form = $instance->form;

        $language = $form->getComponentByStatePath('values.DEPLOYMENT_ROUTING_PUBLIC_DEFAULT_LOCALE');
        $this->assertInstanceOf(Select::class, $language);
        $this->assertSame(['pl', 'br'], array_keys($language->getOptions()));

        $profile = $form->getComponentByStatePath('values.DEPLOYMENT_GAME_DATABASE_GAME_DRIVER_PROFILE');
        $this->assertInstanceOf(Select::class, $profile);
        $this->assertArrayHasKey('nekiro-1.5-8.6', $profile->getOptions());
        $this->assertArrayNotHasKey('auto', $profile->getOptions());
    }

    public function test_deployment_drafts_keep_active_config_and_prepare_a_private_candidate(): void
    {
        $editor = app(SettingsEditor::class);
        $pathKey = 'DEPLOYMENT_ROUTING_ADMIN_PANEL_PATH';
        $passwordKey = 'DEPLOYMENT_APP_DATABASE_PASSWORD';
        $password = "quote' # dollar \${APP_NAME}";
        $activePath = config('admin.panel_path');
        $activeCspSize = config('content-security-policy.reporting.max_request_bytes');
        config()->set([
            'settings.deployment.'.$passwordKey => true,
            'settings.deployment_values.'.$passwordKey => $password,
        ]);
        $plan = $editor->prepare($this->admin, [
            $pathKey => ['action' => 'override', 'value' => 'admin-next'],
            $passwordKey => ['action' => 'copy_deployment'],
            'DEPLOYMENT_APPLICATION_NAME' => ['action' => 'override', 'value' => 'New portal'],
            'DEPLOYMENT_REQUEST_SECURITY_CSP_REPORT_MAX_SIZE' => ['action' => 'override', 'value' => '32 KB'],
            'INTEGRATIONS_GAME_BRIDGE_COMMAND_TTL_TIME' => ['action' => 'override', 'value' => '3m'],
        ]);
        $this->assertContains($pathKey, $plan->warnings);
        $this->assertNotSame($password, $plan->changes[$passwordKey]);
        $editor->apply($this->admin, $plan, true);

        $this->assertSame($activePath, config('admin.panel_path'));
        $this->assertSame(180, config('game-bridge.command_ttl_seconds'));
        $field = SettingsDefinitions::all()[$pathKey];
        $this->assertSame('admin-next', $editor->describe($field)['value']);
        $source = <<<'ENV'
            APP_NAME="Old portal"
            ADMIN_PANEL_PATH=admin
            VITE_APP_NAME="${APP_NAME}"
            ENV;
        $candidate = Dotenv::parse($this->preparedEnvironmentCandidate($source));
        $this->assertSame('admin-next', $candidate['ADMIN_PANEL_PATH']);
        $this->assertSame($password, $candidate['APP_DB_PASSWORD']);
        $this->assertSame('New portal', $candidate['VITE_APP_NAME']);
        $this->assertSame('32KB', $candidate['CSP_REPORT_MAX_REQUEST_SIZE']);
        $this->assertSame($activeCspSize, config('content-security-policy.reporting.max_request_bytes'));
        $this->assertArrayNotHasKey('GAME_BRIDGE_COMMAND_TTL_TIME', $candidate);

        $stream = $this->csvStream();
        app(SettingsCsv::class)->export($this->admin, $stream, includeSecrets: true);
        rewind($stream);
        $export = stream_get_contents($stream);
        fclose($stream);
        $this->assertIsString($export);
        $this->assertStringContainsString($passwordKey, $export);
        $this->assertStringNotContainsString($password, $export);
    }

    public function test_critical_deployment_fields_show_their_impact_before_saving(): void
    {
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(ApplicationSettings::getUrl(panel: 'admin'))->assertOk();

        Livewire::test(ApplicationSettings::class)
            ->assertSee('Critical setting')
            ->assertSee('Changing a critical setting can affect access, security, or service availability.')
            ->assertDontSee('Changing this moves the LAAC database connection to another host.')
            ->set('activeSettingsTab', 'Databases')
            ->assertSee('Changing this moves the LAAC database connection to another host.')
            ->assertSee('A port mismatch can make the LAAC database unreachable.')
            ->set('activeSettingsTab', 'Game Accounts & Characters')
            ->assertSee('Read and write allows authorized moderators to issue and lift bans on linked game accounts.')
            ->set('activeSettingsTab', 'Game World')
            ->assertSee('A wrong host can report an unrelated server or make public status unavailable.')
            ->set('activeSettingsTab', 'Admin Security')
            ->set('data.values.DEPLOYMENT_ROUTING_ADMIN_PANEL_PATH', 'admin-next')
            ->call('save')->assertDispatched('open-modal')
            ->assertSee('Save deployment draft')
            ->assertSee('After deployment, the admin panel uses the new path.');
    }

    public function test_overrides_and_defaults_keep_the_deployment_source_and_zero_value_distinct(): void
    {
        $key = 'MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_AUTOPLAY_TIME';
        config()->set('settings.deployment.'.$key, true);
        config()->set('settings.durations.'.$key, 9);
        $editor = app(SettingsEditor::class);
        $field = SettingsDefinitions::all()[$key];
        $this->assertSame('Deployment', $editor->describe($field)['source']);
        $this->assertSame(9, config($field->path));

        $plan = $editor->prepare($this->admin, [$key => ['action' => 'override', 'value' => '0']]);
        $this->assertSame([$key], $plan->warnings);
        try {
            $editor->apply($this->admin, $plan);
            $this->fail('A deployment override must be explicitly confirmed.');
        } catch (ValidationException) {
            $this->assertSame(9, config($field->path));
        }
        $editor->apply($this->admin, $plan, true);
        $this->assertSame(0, config($field->path));
        $this->assertSame('Override', $editor->describe($field)['source']);

        $default = $editor->prepare($this->admin, [$key => ['action' => 'default']]);
        $editor->apply($this->admin, $default, true);
        $this->assertSame(7, config($field->path));

        $this->artisan('settings:reset', ['key' => $key, '--force' => true])->assertSuccessful();
        $this->assertSame(9, config($field->path));
    }

    public function test_csv_exports_ciphertext_and_only_imports_it_with_the_same_key_and_setting(): void
    {
        $editor = app(SettingsEditor::class);
        $csv = app(SettingsCsv::class);
        $secretKey = 'INTEGRATIONS_SMTP_PASSWORD';
        $secret = 'my-example-smtp-password';
        $plan = $editor->prepare($this->admin, [
            $secretKey => ['action' => 'override', 'value' => $secret],
            'MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_ENABLED' => ['action' => 'override', 'value' => false],
        ]);
        $this->assertContains($secretKey, $plan->warnings);
        $editor->apply($this->admin, $plan, true);

        $raw = app(SettingsStore::class)->connection()->table(SettingsStore::OVERRIDES)
            ->where('key', $secretKey)->value('value');
        $this->assertIsString($raw);
        $this->assertNotSame($secret, $raw);
        $this->assertSame($secret, config('mail.mailers.smtp')['password']);

        $stream = $this->csvStream();
        $csv->export($this->admin, $stream, includeSecrets: true);
        rewind($stream);
        $export = stream_get_contents($stream);
        $this->assertIsString($export);
        $this->assertStringContainsString($raw, $export);
        $this->assertStringNotContainsString($secret, $export);
        $this->assertStringNotContainsString('MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_AUTOPLAY_TIME', $export);

        $editor->recover($secretKey);
        $key = config('settings.encryption_key');
        config()->set('settings.encryption_key', app(SettingCipher::class)->newKey());
        rewind($stream);
        try {
            $csv->preview($this->admin, $stream);
            $this->fail('A copied ciphertext must be rejected when the environment key changes.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Row 2', $exception->getMessage());
        }
        config()->set('settings.encryption_key', $key);

        $wrongField = $this->csvStream();
        fputcsv($wrongField, SettingsCsv::HEADER, escape: '');
        fputcsv($wrongField, ['INTEGRATIONS_SMTP_USERNAME', $raw], escape: '');
        rewind($wrongField);
        try {
            $csv->preview($this->admin, $wrongField);
            $this->fail('A ciphertext from another field must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('not valid for this setting', $exception->getMessage());
        }
        fclose($wrongField);

        rewind($stream);
        $plan = $csv->preview($this->admin, $stream);
        $csv->apply($this->admin, $plan, true);
        fclose($stream);
        $this->assertSame($secret, config('mail.mailers.smtp')['password']);
        $this->assertSame($raw, app(SettingsStore::class)->connection()->table(SettingsStore::OVERRIDES)
            ->where('key', $secretKey)->value('value'));
        $this->assertFalse(config('gallery.enabled'));
    }

    public function test_ordinary_settings_editors_cannot_change_integrations_or_export_secrets(): void
    {
        $actor = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'settings-editor', 'name' => 'Settings editor']);
        $role->permissions()->attach(AdminPermission::query()->whereIn('key', [
            AdminPermissionKey::SettingsView->value, AdminPermissionKey::SettingsUpdate->value,
        ])->pluck('id'));
        $actor->roles()->attach($role);
        $stream = $this->csvStream();

        try {
            app(SettingsCsv::class)->export($actor, $stream, includeSecrets: true);
            $this->fail('Secret export should require a separate permission.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        } finally {
            fclose($stream);
        }

        $this->expectException(HttpException::class);
        app(SettingsEditor::class)->prepare($actor, [
            'INTEGRATIONS_SMTP_HOST' => ['action' => 'override', 'value' => 'smtp.example.org'],
        ]);
    }

    public function test_dependency_notices_allow_saving_until_the_game_capability_is_available(): void
    {
        config()->set('game-bridge.enabled', false);
        $strike = 'GAME_ACCOUNTS_CHARACTERS_MODERATION_NAME_STRIKE_ENABLED';
        $kick = 'GAME_ACCOUNTS_CHARACTERS_MODERATION_NAME_STRIKE_KICK_ENABLED';
        $editor = app(SettingsEditor::class);
        $plan = $editor->prepare($this->admin, [
            $strike => ['action' => 'override', 'value' => false],
            $kick => ['action' => 'override', 'value' => true],
        ]);

        $this->assertContains('Enable Name strike to use this setting.', $plan->notices[$kick]);
        $editor->apply($this->admin, $plan, true);
        $this->assertTrue(config('game-bridge.kick_on_name_strike'));

        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ApplicationSettings::class)
            ->set('activeSettingsTab', 'Game Accounts & Characters')
            ->assertSee('Kick on name strike')
            ->assertSee('Enable Name strike to use this setting.');

        $plan = $editor->prepareImport($this->admin, [
            $strike => 'true',
        ]);
        $this->assertContains('Enable the game bridge in deployment configuration.', $plan->notices[$strike]);
    }

    public function test_smtp_overrides_take_precedence_over_the_deployment_url(): void
    {
        config()->set('mail.mailers.smtp.url', 'smtps://profile:example@legacy.example.org:465');
        config()->set('settings.deployment.INTEGRATIONS_SMTP_HOST', true);
        config()->set('settings.deployment.INTEGRATIONS_SMTP_PASSWORD', true);
        config()->set('settings.deployment.INTEGRATIONS_SMTP_SCHEME', true);
        config()->set('settings.deployment.INTEGRATIONS_SMTP_PORT', true);
        $editor = app(SettingsEditor::class);
        $this->assertSame('legacy.example.org', config('mail.mailers.smtp.host'));
        $plan = $editor->prepare($this->admin, [
            'INTEGRATIONS_SMTP_HOST' => ['action' => 'override', 'value' => 'new.example.org'],
            'INTEGRATIONS_SMTP_PASSWORD' => ['action' => 'override', 'value' => 'new-password'],
        ]);
        $editor->apply($this->admin, $plan, true);

        $this->assertArrayNotHasKey('url', config('mail')['mailers']['smtp']);
        $this->assertSame('smtp', config('mail.mailers.smtp')['transport']);
        $this->assertSame('smtps', config('mail.mailers.smtp')['scheme']);
        $this->assertSame('new.example.org', config('mail.mailers.smtp')['host']);
        $this->assertSame('new-password', config('mail.mailers.smtp')['password']);
        $this->assertSame(465, config('mail.mailers.smtp')['port']);
    }

    public function test_filament_import_requires_confirmation_and_does_not_echo_a_saved_secret(): void
    {
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $content = "key,raw_value\nPORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_COUNT,4\n";
        $csv = UploadedFile::fake()->createWithContent('settings.csv', $content);
        $page = Livewire::test(ApplicationSettings::class)
            ->mountAction('importCsv')
            ->set('mountedActions.0.data.file', [$csv])
            ->callMountedAction()->assertDispatched('open-modal')
            ->assertSee('Set database override');
        $this->assertNotSame(4, config('content.public.homepage_news_limit'));
        $page->call('confirmSettings')->assertNotified('Settings saved');
        $this->assertSame(4, config('content.public.homepage_news_limit'));

        $secret = 'never-in-the-livewire-snapshot';
        $page->call('save', ['INTEGRATIONS_SMTP_PASSWORD' => $secret])->assertDispatched('open-modal')
            ->assertDontSee($secret)->assertSet('data.values.INTEGRATIONS_SMTP_PASSWORD', null)
            ->call('confirmSettings')->assertNotified('Settings saved')->assertDontSee($secret);
        $this->assertSame($secret, config('mail.mailers.smtp.password'));

        $this->travelTo(now('UTC')->setDate(2026, 11, 30)->setTime(13, 30, 0));
        $page->callAction('exportCsv')->assertFileDownloaded('laac-settings-20261130-133000.csv');
    }

    public function test_restoring_a_csv_backup_removes_new_overrides_after_confirmation(): void
    {
        $searchKey = 'GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_MIN_LENGTH';
        $secretKey = 'INTEGRATIONS_SMTP_PASSWORD';
        config()->set('settings.deployment.'.$searchKey, false);
        $editor = app(SettingsEditor::class);
        $csv = app(SettingsCsv::class);
        $plan = $editor->prepare($this->admin, [
            'PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_COUNT' => ['action' => 'override', 'value' => 4],
        ]);
        $editor->apply($this->admin, $plan, true);
        $stream = $this->csvStream();
        $csv->export($this->admin, $stream);
        rewind($stream);
        $backup = stream_get_contents($stream);
        $this->assertIsString($backup);
        $this->assertStringNotContainsString($searchKey, $backup);

        $plan = $editor->prepare($this->admin, [
            $searchKey => ['action' => 'override', 'value' => 3],
            $secretKey => ['action' => 'override', 'value' => 'changed-after-export'],
        ]);
        $editor->apply($this->admin, $plan, true);
        rewind($stream);
        $this->assertSame([], $csv->preview($this->admin, $stream)->changes);
        fclose($stream);

        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $upload = UploadedFile::fake()->createWithContent('settings-backup.csv', $backup);
        $page = Livewire::test(ApplicationSettings::class)->mountAction('importCsv');
        $settingsPage = $page->instance();
        $this->assertInstanceOf(ApplicationSettings::class, $settingsPage);
        $schema = $settingsPage->getSchema('mountedActionSchema0');
        $toggle = $schema?->getComponentByStatePath('restoreMissing');
        $this->assertInstanceOf(Toggle::class, $toggle);
        $help = (string) $toggle->getChildSchema(Toggle::BELOW_CONTENT_SCHEMA_KEY)?->toHtmlString();
        $this->assertStringContainsString('Leave this off to update only the settings listed in the CSV.', $help);
        $this->assertStringContainsString('Encrypted fields change only when the CSV includes them.', $help);

        $page->set('mountedActions.0.data.file', [$upload])
            ->set('mountedActions.0.data.restoreMissing', true)
            ->callMountedAction()->assertDispatched('open-modal')
            ->assertSee('Minimum character search length')
            ->assertSee('Restore inherited value')
            ->assertSeeHtml('theme-scrollbar max-h-[min(24rem,50dvh)]');
        $this->assertSame(3, config('game-characters.search.minimum_length'));

        $page->call('confirmSettings')->assertNotified('Settings saved');
        $this->assertDatabaseMissing(SettingsStore::OVERRIDES, ['key' => $searchKey], 'app');
        $this->assertSame(2, config('game-characters.search.minimum_length'));
        $this->assertSame('changed-after-export', config('mail.mailers.smtp.password'));
    }

    public function test_filament_explains_fields_and_confirms_a_batch_before_saving(): void
    {
        config()->set('settings.deployment.PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_COUNT', true);
        config()->set('settings.deployment.SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME', false);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(ApplicationSettings::class)
            ->assertSee('Number of recent news items displayed on the homepage.')
            ->assertSee('Export CSV')->assertSee('Import CSV')->assertSee('Refresh settings cache')
            ->set('data.values.PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_COUNT', '3')
            ->set('activeSettingsTab', 'Support')
            ->assertDontSee('Number of recent news items displayed on the homepage.')
            ->set('data.values.SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME', '3m')
            ->call('save')->assertDispatched('open-modal')
            ->assertSee('Sensitive setting or deployment override')
            ->call('confirmSettings')->assertNotified('Settings saved');
        $this->assertSame(3, config('content.public.homepage_news_limit'));
        $this->assertSame(180, app(SupportConfiguration::class)->adminMessageEditWindowSeconds());

        $form = $page->instance()->form;
        $themeField = $form->getComponentByStatePath('values.PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME');
        $this->assertInstanceOf(Select::class, $themeField);
        $this->assertSame(['harbor' => 'Harbor', 'main' => 'Main'], $themeField->getOptions());
        $newsLimit = $form->getComponentByStatePath('values.PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_COUNT');
        $this->assertInstanceOf(TextInput::class, $newsLimit);
        $this->assertStringNotContainsString(
            '<code>_TIME</code>',
            (string) $newsLimit->getChildSchema(TextInput::AFTER_LABEL_SCHEMA_KEY)?->toHtmlString(),
        );

        $editWindow = $form->getComponentByStatePath('values.SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME');
        $this->assertInstanceOf(TextInput::class, $editWindow);
        $timeBadge = (string) $editWindow->getChildSchema(TextInput::AFTER_LABEL_SCHEMA_KEY)?->toHtmlString();
        $this->assertStringContainsString(
            'aria-label="Environment key SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME"',
            $timeBadge,
        );
        $this->assertStringContainsString('<code>_TIME</code>', $timeBadge);
        $this->assertStringContainsString(
            'aria-description="Use a duration such as 60s or 1m.',
            $timeBadge,
        );

        $maxSize = $form->getComponentByStatePath('values.SUPPORT_ATTACHMENTS_MAX_FILE_SIZE');
        $this->assertInstanceOf(TextInput::class, $maxSize);
        $sizeBadge = (string) $maxSize->getChildSchema(TextInput::AFTER_LABEL_SCHEMA_KEY)?->toHtmlString();
        $this->assertStringContainsString('<code>_SIZE</code>', $sizeBadge);
        $this->assertStringContainsString(
            'aria-description="Use a whole size such as 256KiB or 1MB.',
            $sizeBadge,
        );

        $timeout = $form->getComponentByStatePath('values.INTEGRATIONS_TURNSTILE_CONNECT_TIMEOUT_TIME');
        $this->assertInstanceOf(TextInput::class, $timeout);
        $this->assertStringContainsString(
            'aria-description="Use 1s to 10s, for example 5s. For reference, 1m equals 60s.',
            (string) $timeout->getChildSchema(TextInput::AFTER_LABEL_SCHEMA_KEY)?->toHtmlString(),
        );

        $supportLogLevel = $form->getComponentByStatePath('values.DEPLOYMENT_LOGGING_SUPPORT_LEVEL');
        $this->assertInstanceOf(Select::class, $supportLogLevel);
        $keyIcon = (string) $supportLogLevel->getChildSchema(Select::AFTER_LABEL_SCHEMA_KEY)?->toHtmlString();
        $this->assertStringContainsString('aria-label="Environment key SUPPORT_OPERATIONS_LOG_LEVEL"', $keyIcon);
        $this->assertStringContainsString('x-tooltip="settingsKeyTooltip($el, $store.theme)"', $keyIcon);
        $this->assertStringNotContainsString('aria-label="Environment key DEPLOYMENT_LOGGING_SUPPORT_LEVEL"', $keyIcon);
        $this->assertSame(
            ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'],
            array_keys($supportLogLevel->getOptions()),
        );
        $formats = $form->getComponentByStatePath('values.GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_ALLOWED_FORMATS');
        $this->assertInstanceOf(Select::class, $formats);
        $this->assertTrue($formats->isMultiple());
        $this->assertInstanceOf(
            TextInput::class,
            $form->getComponentByStatePath('values.INTEGRATIONS_TURNSTILE_PROTECTED_FORMS'),
        );

        $tabs = $form->getComponents()[0];
        $this->assertInstanceOf(Tabs::class, $tabs);
        $settingsTabs = $tabs->getChildSchema()?->getComponents() ?? [];
        $this->assertNotEmpty($settingsTabs);
        $tabLabels = [];
        foreach ($settingsTabs as $tab) {
            $this->assertInstanceOf(Tab::class, $tab);
            $label = (string) $tab->getLabel();
            $tabLabels[] = $label;
            $sections = $tab->getChildSchema()?->getComponents() ?? [];
            $this->assertNotEmpty($sections);
            $headings = [];
            foreach ($sections as $section) {
                $this->assertInstanceOf(Section::class, $section);
                $heading = (string) $section->getHeading();
                $this->assertTrue($section->isCollapsible(), "{$label} / {$heading}");
                $this->assertTrue($section->isCollapsed(), "{$label} / {$heading}");
                $headings[] = $heading;
            }

            $this->assertNotContains('Advanced', $headings);
            if ($label === 'Integrations') {
                $this->assertSame(['Email delivery', 'SMTP', 'Turnstile', 'Game bridge'], $headings);
            }
        }
        $this->assertNotContains('Deployment', $tabLabels);
        foreach (['Integrations', 'Databases', 'Infrastructure', 'System'] as $label) {
            $this->assertContains($label, $tabLabels);
        }

        $definitions = SettingsDefinitions::all();
        $movedSettings = [
            'PORTAL_CONTENT_ADVANCED_PUBLICATION_BATCH_SIZE' => 'Publishing and SEO',
            'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_BATCH_SIZE' => 'Media cleanup',
            'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_RESET_REQUESTS_PER_WINDOW' => 'Password change and reset',
            'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_BATCH_SIZE' => 'Two-factor authentication',
            'GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_SYNC_SCHEDULE' => 'Bans',
            'GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONCILIATION_BATCH_SIZE' => 'Account reconciliation',
            'GAME_WORLD_ADVANCED_DEATHS_SNAPSHOT_LIMIT' => 'Synchronization',
            'GUILDS_WARS_ADVANCED_GUILD_WRITE_BACKEND' => 'Guilds',
            'HOUSES_ADVANCED_MAXIMUM_ROWS' => 'Synchronization',
            'ADMIN_SECURITY_ADVANCED_LOGIN_HISTORY_CLEANUP_SCHEDULE' => 'Login history',
        ];
        foreach ($movedSettings as $key => $heading) {
            $this->assertSame($heading, $definitions[$key]->group);
        }
    }

    public function test_turnstile_hostnames_can_move_from_env_to_database_with_object_deserialization_disabled(): void
    {
        $key = 'INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES';
        $hostnames = ['laac.test', 'play.example.org'];
        config()->set([
            'cache.default' => 'database',
            'cache.stores.database.connection' => 'app',
            'cache.serializable_classes' => false,
            'settings.deployment.'.$key => true,
            'human-challenge.turnstile.allowed_hostnames' => $hostnames,
        ]);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ApplicationSettings::class)
            ->call('stageSourceAction', $key, 'override')
            ->call('save')->assertDispatched('open-modal')
            ->assertSee('Sensitive setting or deployment override');
        $this->assertDatabaseMissing(SettingsStore::OVERRIDES, ['key' => $key], 'app');

        $page->call('confirmSettings')->assertNotified('Settings saved');
        $this->assertDatabaseHas(SettingsStore::OVERRIDES, [
            'key' => $key,
            'value' => json_encode($hostnames, JSON_THROW_ON_ERROR),
        ], 'app');
    }

    public function test_source_menu_previews_and_undoes_changes_before_saving(): void
    {
        $key = 'MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_AUTOPLAY_TIME';
        config()->set('gallery.enabled', true);
        config()->set('gallery.sidebar_enabled', true);
        config()->set('settings.deployment.'.$key, true);
        config()->set('settings.durations.'.$key, 9);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ApplicationSettings::class)
            ->set('activeSettingsTab', 'Media, Gallery & Downloads')
            ->assertDontSee('Value source')
            ->assertSee('Source options for Photo rotation interval')
            ->assertSee('Save .env value to database')
            ->set('data.values.'.$key, '12')
            ->call('stageSourceAction', $key, 'default')
            ->assertSet('data.values.'.$key, '7s')
            ->assertSee('Database after save')
            ->assertSee('Undo source change');
        $this->assertSame(9, config('gallery.sidebar_autoplay_seconds'));

        $page->call('stageSourceAction', $key, 'undo')->assertSet('data.values.'.$key, '12')
            ->call('stageSourceAction', $key, 'override')->assertSet('data.values.'.$key, '9s')
            ->call('save')->assertDispatched('open-modal')
            ->call('confirmSettings')->assertNotified('Settings saved')
            ->assertSee('Use value from .env');
        $this->assertSame('9', app(SettingsStore::class)->connection()->table(SettingsStore::OVERRIDES)
            ->where('key', $key)->value('value'));

        $page->call('stageSourceAction', $key, 'default')->assertSet('data.values.'.$key, '7s')
            ->set('data.values.'.$key, '15')
            ->call('save')->assertDispatched('open-modal')
            ->call('confirmSettings')->assertNotified('Settings saved');
        $this->assertSame(15, config('gallery.sidebar_autoplay_seconds'));

        $page->call('stageSourceAction', $key, 'inherit')->assertSet('data.values.'.$key, '9s')
            ->assertSee('.env after save')->call('save')->assertNotified('Settings saved');
        $this->assertSame(9, config('gallery.sidebar_autoplay_seconds'));
        $this->assertDatabaseMissing(SettingsStore::OVERRIDES, ['key' => $key], 'app');
    }

    public function test_admin_edit_window_accepts_explicit_units_and_shows_a_compact_duration(): void
    {
        $key = 'SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME';
        config()->set('settings.deployment.'.$key, false);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $path = 'data.values.'.$key;
        $support = app(SupportConfiguration::class);
        $page = Livewire::test(ApplicationSettings::class)
            ->set('activeSettingsTab', 'Support')
            ->assertSeeHtml('aria-description="Use a duration such as 60s or 1m. '
                .'A number without a suffix means seconds."')
            ->assertSet($path, '5m')
            ->set($path, '0')->call('save')->assertNotified('Settings saved')
            ->assertSet($path, '0s');
        $this->assertSame(0, $support->adminMessageEditWindowSeconds());

        $page->set($path, '300s')->call('save')->assertNotified('Settings saved')->assertSet($path, '5m');
        $this->assertSame(300, $support->adminMessageEditWindowSeconds());

        $page->set($path, '2m')->call('save')->assertNotified('Settings saved')->assertSet($path, '2m');
        $this->assertSame(120, $support->adminMessageEditWindowSeconds());

        $page->set($path, '5m')->call('save')->assertNotified('Settings saved')->assertSet($path, '5m');
        $this->assertSame(300, $support->adminMessageEditWindowSeconds());
        $this->assertDatabaseHas(SettingsStore::OVERRIDES, ['key' => $key, 'value' => '"5m"'], 'app');

        $page->set($path, 'invalid-duration')
            ->set('activeSettingsTab', 'Portal & Content')
            ->call('save')
            ->assertHasErrors([$path])
            ->assertSet('activeSettingsTab', 'Support');
        $this->assertSame(300, $support->adminMessageEditWindowSeconds());
    }

    public function test_defaults_use_the_current_catalog_and_sync_preserves_overrides(): void
    {
        $retention = 'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_TIME';
        $editWindow = 'SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME';
        $obsoleteDefault = 'OBSOLETE_DEVELOPMENT_DEFAULT';
        config()->set('settings.deployment.'.$retention, false);

        $this->assertDatabaseHas(SettingsStore::DEFAULTS, ['key' => $retention, 'value' => '"30d"'], 'app');
        $store = app(SettingsStore::class);
        $connection = $store->connection();
        $connection->table(SettingsStore::DEFAULTS)->insert(['key' => $obsoleteDefault, 'value' => '1']);

        $editor = app(SettingsEditor::class);
        $plan = $editor->prepare($this->admin, [$editWindow => ['action' => 'override', 'value' => '2h']]);
        $editor->apply($this->admin, $plan, confirmed: true);
        $this->artisan('settings:sync-defaults')->assertSuccessful();

        $this->assertDatabaseMissing(SettingsStore::DEFAULTS, ['key' => $obsoleteDefault], 'app');
        $this->assertDatabaseCount(SettingsStore::DEFAULTS, count(SettingsDefinitions::all()) + 1, 'app');
        $this->assertDatabaseHas(SettingsStore::OVERRIDES, ['key' => $editWindow, 'value' => '"2h"'], 'app');
        $this->assertSame(2592000, config('support.attachments.retention.after_seconds'));
        $this->assertSame(7200, app(SupportConfiguration::class)->adminMessageEditWindowSeconds());
    }

    public function test_file_sizes_save_without_rounding_and_are_validated_when_loaded_from_storage(): void
    {
        $key = 'SUPPORT_ATTACHMENTS_MAX_FILE_SIZE';
        config()->set('settings.deployment.'.$key, false);
        $editor = app(SettingsEditor::class);
        $plan = $editor->prepare($this->admin, [$key => ['action' => 'override', 'value' => '400 KB']]);
        $editor->apply($this->admin, $plan);
        $this->assertSame(400_000, app(SupportConfiguration::class)->attachmentMaxFileSizeBytes());

        $store = app(SettingsStore::class);
        $row = $store->connection()->table(SettingsStore::OVERRIDES)->where('key', $key);
        $this->assertSame('"400KB"', $row->value('value'));
        $row->update(['value' => '"128KB"']);
        $store->advanceRevision($store->lockRevision());
        app(SettingsSnapshot::class)->clear();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Enter a size in the range 128KiB to 20MiB.');
        app(SupportConfiguration::class)->attachmentMaxFileSizeBytes();
    }

    public function test_time_settings_are_validated_when_loaded_from_storage(): void
    {
        $key = 'SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME';
        $store = app(SettingsStore::class);
        $store->connection()->table(SettingsStore::OVERRIDES)->insert(['key' => $key, 'value' => '86401']);
        $store->advanceRevision($store->lockRevision());
        app(SettingsSnapshot::class)->clear();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Enter a duration between 0s and 86400s.');
        app(SupportConfiguration::class)->adminMessageEditWindowSeconds();
    }

    public function test_secret_source_can_be_restored_without_exposing_its_values(): void
    {
        $databaseSecret = 'baza-żółć';
        $deploymentSecret = 'deployment-password';
        config()->set('settings.deployment.INTEGRATIONS_SMTP_PASSWORD', true);
        config()->set('mail.mailers.smtp.url', 'smtp://profile:'.$deploymentSecret.'@example.org');
        config()->set('human-challenge.turnstile.secret_key', '');
        $editor = app(SettingsEditor::class);
        $plan = $editor->prepare($this->admin, [
            'INTEGRATIONS_SMTP_PASSWORD' => ['action' => 'override', 'value' => $databaseSecret],
        ]);
        $editor->apply($this->admin, $plan, true);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $smtpInput = 'data-settings-secret="INTEGRATIONS_SMTP_PASSWORD"';
        $turnstileInput = 'data-settings-secret="INTEGRATIONS_TURNSTILE_SECRET_KEY"';

        Livewire::test(ApplicationSettings::class)
            ->set('activeSettingsTab', 'Integrations')
            ->assertSeeHtml($smtpInput.' placeholder="*********"')
            ->call('stageSourceAction', 'INTEGRATIONS_SMTP_PASSWORD', 'inherit')
            ->assertSet('data.values.INTEGRATIONS_SMTP_PASSWORD', null)
            ->assertSee('.env after save')
            ->assertDontSee($databaseSecret)
            ->assertDontSee($deploymentSecret)
            ->call('save')->assertDispatched('open-modal')
            ->call('confirmSettings')->assertNotified('Settings saved')
            ->assertSeeHtml($smtpInput.' placeholder="*******************"')
            ->assertSeeHtml($turnstileInput)
            ->assertDontSeeHtml($turnstileInput.' placeholder="*')
            ->assertSet('data.values.INTEGRATIONS_SMTP_PASSWORD', null)
            ->assertDontSee($deploymentSecret);
        $this->assertSame($deploymentSecret, config('mail.mailers.smtp.password'));
        $this->assertDatabaseMissing(SettingsStore::OVERRIDES, ['key' => 'INTEGRATIONS_SMTP_PASSWORD'], 'app');
    }

    public function test_shop_settings_require_an_eligible_default_town_and_keep_it_editable(): void
    {
        $enabled = 'data.values.ITEM_SHOP_CATALOG_ENABLED';
        $town = 'data.values.ITEM_SHOP_DELIVERY_DEFAULT_TOWN_ID';
        $mode = 'data.values.ITEM_SHOP_DELIVERY_USE_CHARACTER_TOWN';
        $excluded = 'data.values.ITEM_SHOP_DELIVERY_EXCLUDED_TOWN_IDS';
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(ApplicationSettings::class)->set('activeSettingsTab', 'Item Shop');

        $page->set($enabled, true)->set($mode, true)->call('save')->assertHasErrors($town)
            ->assertSee('Set a default delivery town ID to enable Item Shop.');
        $this->assertFalse(config('item-shop.enabled'));

        $instance = $page->instance();
        $this->assertInstanceOf(ApplicationSettings::class, $instance);
        $field = $instance->form->getComponentByStatePath('values.ITEM_SHOP_DELIVERY_DEFAULT_TOWN_ID');
        $this->assertInstanceOf(TextInput::class, $field);
        $this->assertFalse($field->isDisabled());

        $page->set($town, 3)->set($excluded, '3, 7')->call('save')->assertHasErrors($excluded)
            ->assertSee('The default delivery town cannot be excluded.');
        $page->set($excluded, 'rook')->call('save')->assertHasErrors($excluded);
        $page->set($excluded, '7, 9')->call('save')->assertHasNoErrors()->assertNotified('Settings saved');
        $this->assertTrue(config('item-shop.enabled'));
        $this->assertTrue(config('item-shop.use_character_town'));
        $this->assertSame(3, config('item-shop.default_town_id'));
        $this->assertSame('7,9', config('item-shop.excluded_town_ids'));

        $page->set($town, null)->call('save')->assertHasErrors($town);
        $this->assertSame(3, config('item-shop.default_town_id'));
    }

    public function test_item_shop_groups_stripe_settings_under_payments(): void
    {
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(ApplicationSettings::class)->set('activeSettingsTab', 'Item Shop');
        $page->assertSeeTextInOrder(['Catalog', 'Payments', 'Stripe', 'Point purchases', 'Delivery']);
        $instance = $page->instance();
        $this->assertInstanceOf(ApplicationSettings::class, $instance);

        $mode = $instance->form->getComponentByStatePath('values.ITEM_SHOP_PAYMENTS_STRIPE_MODE');
        $this->assertInstanceOf(Select::class, $mode);
        $stripe = $mode->getContainer()->getParentComponent();
        $this->assertInstanceOf(Section::class, $stripe);
        $this->assertSame('Stripe', $stripe->getHeading());
        $this->assertTrue($stripe->isCollapsed());

        $payments = $stripe->getContainer()->getParentComponent();
        $this->assertInstanceOf(Section::class, $payments);
        $this->assertSame('Payments', $payments->getHeading());
        foreach ([
            'ENABLED',
            'SANDBOX_WALLET',
            'COUNTRIES',
            'SANDBOX_API_KEY',
            'SANDBOX_WEBHOOK_SECRET',
            'LIVE_API_KEY',
            'LIVE_WEBHOOK_SECRET',
            'RECONCILIATION_SCHEDULE',
        ] as $suffix) {
            $key = 'ITEM_SHOP_PAYMENTS_STRIPE_'.$suffix;
            $field = $instance->form->getComponentByStatePath('values.'.$key);
            $this->assertNotNull($field, $key);
            $this->assertSame($stripe, $field->getContainer()->getParentComponent(), $key);
        }
    }

    public function test_shop_delivery_backend_can_be_switched_through_settings(): void
    {
        $editor = app(SettingsEditor::class);
        foreach (['globalevent', 'bridge'] as $backend) {
            $changes = ['ITEM_SHOP_DELIVERY_BACKEND' => ['action' => 'override', 'value' => $backend]];
            $editor->apply($this->admin, $editor->prepare($this->admin, $changes), true);
            $this->assertSame($backend, config('item-shop.delivery_backend'));
        }
    }

    public function test_stripe_country_selection_can_be_saved_validated_and_cleared(): void
    {
        $key = 'ITEM_SHOP_PAYMENTS_STRIPE_COUNTRIES';
        config(['item-shop.payments.stripe.enabled' => true]);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(ApplicationSettings::class)->set('activeSettingsTab', 'Item Shop');
        $instance = $page->instance();
        $this->assertInstanceOf(ApplicationSettings::class, $instance);
        $field = $instance->form->getComponentByStatePath('values.'.$key);
        $this->assertInstanceOf(Select::class, $field);
        $this->assertTrue($field->isMultiple());
        $this->assertArrayHasKey('PL', $field->getOptions());

        $path = 'data.values.'.$key;
        $page->set($path, ['PL', 'BR'])->call('save')->assertHasNoErrors()->assertNotified('Settings saved');
        $this->assertSame(['PL', 'BR'], config('item-shop.payments.stripe.countries'));

        $page->set($path, ['ZZ'])->call('save')->assertHasErrors($path);
        $this->assertSame(['PL', 'BR'], config('item-shop.payments.stripe.countries'));

        $page->set($path, [])->call('save')->assertHasNoErrors()->assertNotified('Settings saved');
        $this->assertSame([], config('item-shop.payments.stripe.countries'));
    }

    public function test_stripe_credentials_must_match_their_field_before_they_can_be_saved(): void
    {
        $invalid = [
            'ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_WEBHOOK_SECRET' => 'hsec_test_fixture',
            'ITEM_SHOP_PAYMENTS_STRIPE_LIVE_WEBHOOK_SECRET' => 'Your webhook signing secret is whsec_test_fixture',
            'ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_API_KEY' => 'pk_test_fixture',
            'ITEM_SHOP_PAYMENTS_STRIPE_LIVE_API_KEY' => 'sk_test_fixture',
        ];
        $editor = app(SettingsEditor::class);
        foreach ($invalid as $key => $value) {
            try {
                $editor->prepare($this->admin, [$key => ['action' => 'override', 'value' => $value]]);
                $this->fail('Invalid credentials must be rejected before the settings review.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($key, $exception->errors());
                $this->assertStringNotContainsString($value, $exception->getMessage());
            }
        }

        $this->assertDatabaseCount(SettingsStore::OVERRIDES, 0, 'app');
    }

    public function test_stripe_sandbox_wallet_switch_is_confirmed_and_applied_from_settings(): void
    {
        $key = 'ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_WALLET';
        $editor = app(SettingsEditor::class);
        $plan = $editor->prepare($this->admin, [$key => ['action' => 'override', 'value' => true]]);

        $this->assertContains($key, $plan->warnings);
        $editor->apply($this->admin, $plan, true);

        $this->assertTrue(config('item-shop.payments.stripe.sandbox_wallet'));
    }

    public function test_stripe_modes_keep_separate_encrypted_keys_when_the_active_mode_changes(): void
    {
        $keys = [
            'ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_API_KEY' => ['sandbox_key', 'sk_test_settings_fixture'],
            'ITEM_SHOP_PAYMENTS_STRIPE_LIVE_API_KEY' => ['live_key', 'sk_live_settings_fixture'],
            'ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_WEBHOOK_SECRET' => ['sandbox_webhook_secret', 'whsec_sandbox_fixture'],
            'ITEM_SHOP_PAYMENTS_STRIPE_LIVE_WEBHOOK_SECRET' => ['live_webhook_secret', 'whsec_live_fixture'],
        ];
        $editor = app(SettingsEditor::class);
        $changes = array_map(fn (array $pair): array => ['action' => 'override', 'value' => $pair[1]], $keys);
        $editor->apply($this->admin, $editor->prepare($this->admin, $changes), true);
        $editor->apply($this->admin, $editor->prepare($this->admin, [
            'ITEM_SHOP_PAYMENTS_STRIPE_MODE' => ['action' => 'override', 'value' => 'live'],
        ]), true);

        $this->assertSame('live', config('item-shop.payments.stripe.mode'));
        foreach ($keys as $key => [$path, $secret]) {
            $this->assertSame($secret, config('item-shop.payments.stripe.'.$path));
            $raw = app(SettingsStore::class)->connection()->table(SettingsStore::OVERRIDES)
                ->where('key', $key)->value('value');
            $this->assertIsString($raw);
            $this->assertStringNotContainsString($secret, $raw);
        }
    }

    public function test_scheduler_reads_the_current_database_override_when_it_is_built(): void
    {
        $editor = app(SettingsEditor::class);
        $plan = $editor->prepare($this->admin, [
            'PORTAL_CONTENT_PUBLISHING_SEO_SCHEDULED_PUBLICATION_ENABLED' => ['action' => 'override', 'value' => true],
            'PORTAL_CONTENT_ADVANCED_PUBLICATION_SCHEDULE' => ['action' => 'override', 'value' => '17 * * * *'],
            'ITEM_SHOP_PAYMENTS_STRIPE_RECONCILIATION_SCHEDULE' => ['action' => 'override', 'value' => '*/7 * * * *'],
        ]);
        $editor->apply($this->admin, $plan, true);

        $events = collect(app(Schedule::class)->events());
        $content = $events->first(fn ($event): bool => str_contains($event->command ?? '', 'content:publish-due'));
        $this->assertNotNull($content);
        $this->assertSame('17 * * * *', $content->expression);

        $stripe = $events->first(
            fn ($event): bool => str_contains($event->command ?? '', 'shop:reconcile-stripe-payments'),
        );
        $this->assertNotNull($stripe);
        $this->assertSame('*/7 * * * *', $stripe->expression);
    }

    private function preparedEnvironmentCandidate(string $source): string
    {
        $sourceFileName = $this->app->environmentFile();
        $sourceDirectory = $this->app->environmentPath();
        $directory = sys_get_temp_dir().'/laac-settings-'.bin2hex(random_bytes(8));
        File::makeDirectory($directory, 0700);
        try {
            File::put($directory.'/.env', $source);
            $this->app->useEnvironmentPath($directory)->loadEnvironmentFrom('.env');
            $destination = $directory.'/.env.candidate';
            $this->artisan('settings:deployment:prepare', ['destination' => $destination])->assertSuccessful();
            $this->assertSame($source, File::get($directory.'/.env'));
            if (PHP_OS_FAMILY !== 'Windows') {
                $this->assertSame(0600, fileperms($destination) & 0777);
            }
            $candidate = File::get($destination);
            $this->artisan('settings:deployment:prepare', ['destination' => $destination])->assertFailed();
            $this->assertSame($candidate, File::get($destination));

            return $candidate;
        } finally {
            $this->app->useEnvironmentPath($sourceDirectory)->loadEnvironmentFrom($sourceFileName);
            File::deleteDirectory($directory);
        }
    }

    /** @return resource */
    private function csvStream()
    {
        $stream = fopen('php://memory', 'w+b');
        $this->assertIsResource($stream);

        return $stream;
    }
}
