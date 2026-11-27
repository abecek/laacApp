<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Content\CmsPageEditor;
use App\Application\Content\GenerateSitemap;
use App\Application\Downloads\ManageReleases;
use App\Application\Downloads\ReleaseFiles;
use App\Application\Downloads\UploadRelease;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Filament\Resources\CmsPages\Pages\EditCmsPage;
use App\Filament\Resources\DownloadResources\DownloadResourceResource;
use App\Filament\Resources\DownloadResources\Pages\ListDownloads;
use App\Filament\Resources\DownloadResources\Pages\ViewDownload;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\Content\ContentEntry;
use App\Models\Downloads\DownloadRelease;
use App\Models\Downloads\DownloadResource;
use Carbon\CarbonImmutable;
use Database\Seeders\AdminRoleSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class DownloadsTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/laac-downloads-'.Str::uuid();
        config()->set([
            'downloads.root' => $this->root,
            'downloads.nginx_acceleration' => false,
            'downloads.keep_older_releases' => false,
            'downloads.api_auth' => false,
            'downloads.max_file_bytes' => 1024,
        ]);
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_resources_show_current_version_and_sort_release_dates(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $now = CarbonImmutable::parse('2026-11-26 12:00:00', 'UTC');
        $this->travelTo($now);

        $pinned = DownloadResource::query()->create(['key' => 'client', 'name' => 'Client']);
        $older = $pinned->releases()->forceCreate([
            'version' => 'v1', 'version_key' => 'v1', 'status' => 'published', 'published_at' => $now->subHours(2),
        ]);
        $pinned->releases()->forceCreate([
            'version' => 'v2', 'version_key' => 'v2', 'status' => 'published', 'published_at' => $now->subMinutes(15),
        ]);
        $pinned->forceFill(['pinned_release_id' => $older->id])->save();
        $pinned->releases()->forceCreate([
            'version' => 'v3', 'version_key' => 'v3', 'status' => 'scheduled', 'published_at' => $now->addHours(2),
        ]);

        $due = DownloadResource::query()->create(['key' => 'patch', 'name' => 'Patch']);
        $due->releases()->forceCreate([
            'version' => 'v1', 'version_key' => 'v1', 'status' => 'scheduled', 'published_at' => $now->subHour(),
        ]);

        $unavailable = DownloadResource::query()->create(['key' => 'beta', 'name' => 'Beta']);
        $unavailable->releases()->forceCreate([
            'version' => 'v1', 'version_key' => 'v1', 'status' => 'withdrawn', 'published_at' => $now->subHours(3),
        ]);
        $unavailable->releases()->forceCreate([
            'version' => 'v2', 'version_key' => 'v2', 'status' => 'scheduled', 'published_at' => $now->addHour(),
        ]);
        $unavailable->releases()->forceCreate([
            'version' => 'v3', 'version_key' => 'v3', 'status' => 'scheduled', 'published_at' => $now->addHours(3),
        ]);

        Livewire::test(ListDownloads::class)
            ->assertActionDisabled(TestAction::make('delete')->table($pinned))
            ->assertActionDisabled(TestAction::make('delete')->table($due))
            ->assertSee('Current Version')
            ->assertTableColumnStateSet('current_version', 'v1', $pinned)
            ->assertTableColumnStateSet('current_version', 'v1', $due)
            ->assertTableColumnStateSet('current_version', null, $unavailable)
            ->assertSee('Published at')
            ->assertSee('Scheduled at')
            ->assertSee('2026-11-26 11:45 UTC')
            ->assertSee('2026-11-26 13:00 UTC')
            ->assertDontSee('2026-11-26 10:00 UTC')
            ->assertDontSee('2026-11-26 15:00 UTC')
            ->assertSee('—')
            ->assertTableColumnStateSet('latest_published_at', null, $unavailable)
            ->assertTableColumnStateSet('next_scheduled_at', null, $due)
            ->sortTable('latest_published_at', 'asc')
            ->assertCanSeeTableRecords([$due, $pinned, $unavailable], inOrder: true)
            ->sortTable('latest_published_at', 'desc')
            ->assertCanSeeTableRecords([$pinned, $due, $unavailable], inOrder: true)
            ->sortTable('next_scheduled_at', 'asc')
            ->assertCanSeeTableRecords([$unavailable, $pinned, $due], inOrder: true)
            ->sortTable('next_scheduled_at', 'desc')
            ->assertCanSeeTableRecords([$pinned, $unavailable, $due], inOrder: true);

        $this->travelTo($now->addHour());
        Livewire::test(ListDownloads::class)
            ->assertTableColumnStateSet('current_version', 'v2', $unavailable)
            ->assertTableColumnStateSet('latest_published_at', $now->addHour(), $unavailable)
            ->assertTableColumnStateSet('next_scheduled_at', $now->addHours(3), $unavailable);
    }

    public function test_package_lifecycle_and_scheduled_visibility(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $this->get(DownloadResourceResource::getUrl())->assertOk()
            ->assertSee('No download resources yet')->assertSee('Upload package')->assertSee('New resource');
        $this->get(DownloadResourceResource::getUrl('upload'))->assertOk()
            ->assertSee('name="resource_name"', false)->assertSee('type="file"', false)
            ->assertSee('data-download-dropzone', false)
            ->assertSee('game-client-windows')->assertSee('2026.11-beta')->assertSee('Back to downloads')
            ->assertDontSee('Last added version');

        $startUrl = route('admin.downloads.start-version');
        $data = ['key' => 'client', 'resource_name' => 'Windows client', 'version' => 'v1', 'size' => 6];
        $this->postJson($startUrl, [...$data, 'name' => 'invalid.php'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson($startUrl, [...$data, 'name' => 'client.zip', 'version' => 'Latest'])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertDatabaseMissing('download_resources', ['key' => 'client']);
        $started = $this->postJson($startUrl, [...$data, 'name' => 'client.zip'])->assertCreated();
        $release = DownloadRelease::query()->sole();
        $detailsUrl = DownloadResourceResource::getUrl('view', ['record' => $release->download_resource_id]);
        $started->assertJsonPath('redirect_url', $detailsUrl);
        $this->get(DownloadResourceResource::getUrl())->assertOk()
            ->assertSee('Windows client')->assertSeeText('View')->assertSee('Upload package')
            ->assertSee('href="'.e($detailsUrl).'"', false)
            ->assertDontSee('Manage releases')->assertDontSee('Upload new version');
        $draftUploadUrl = DownloadResourceResource::getUrl('upload', [
            'resource' => $release->download_resource_id, 'release' => $release->id,
        ]);
        $this->get($detailsUrl)->assertOk()->assertSee('v1')->assertDontSee('type="file"', false)
            ->assertDontSee('data-download-upload', false)->assertSee('Upload new version')
            ->assertSeeInOrder(['Create draft', 'Versions', 'v1'])
            ->assertSee('Launcher API')->assertSee('Current release JSON')->assertSee('Version JSON')
            ->assertSee('href="'.url('/api/v1/downloads/client/versions/latest').'"', false)
            ->assertSee('href="'.url('/api/v1/downloads/client/versions/v1').'"', false)
            ->assertSee('href="'.e($draftUploadUrl).'"', false)
            ->assertSee('2026.11-beta')->assertSee('Back to downloads')->assertSee('Delete resource');
        $this->get($draftUploadUrl)->assertOk()->assertSee('Draft version v1')
            ->assertSee('data-download-dropzone', false)
            ->assertSee('action="'.route('admin.downloads.start', $release->id).'"', false)
            ->assertSee('data-return-url="'.$detailsUrl.'"', false)
            ->assertDontSee('name="version"', false)->assertDontSee('name="notes"', false)
            ->assertDontSee('Last added version');
        $uploadUrl = DownloadResourceResource::getUrl('upload', ['resource' => $release->download_resource_id]);
        $this->get($uploadUrl)->assertOk()->assertSee('Windows client')->assertDontSee('name="resource_name"', false)
            ->assertSeeText('Last added version v1')
            ->assertSee('Back to resource')->assertSee('href="'.$detailsUrl.'"', false);
        $failedDraft = $this->from($detailsUrl)->post(route('admin.downloads.release', $release->download_resource_id), [
            'version' => 'v1',
        ])->assertRedirect($detailsUrl)->assertSessionHasErrors('version', errorBag: 'download-draft');
        $sessionCookie = (string) config('session.cookie');
        $cookie = $failedDraft->getCookie($sessionCookie);
        $this->assertNotNull($cookie);
        $this->withCookie($sessionCookie, $cookie->getValue());
        $this->get($detailsUrl)->assertOk()->assertSee('This resource already has that version.')
            ->assertSee('id="download-draft-version-error"', false);
        $this->from($detailsUrl)->post(route('admin.downloads.release', [$release->download_resource_id, $release->id]), [
            'version' => 'bad version',
            'notes' => 'Keep these unsaved notes',
        ])->assertRedirect($detailsUrl)->assertSessionHasErrors('version', errorBag: 'download-release-'.$release->id);
        $this->get($detailsUrl)->assertOk()->assertSee('Keep these unsaved notes')
            ->assertSee('id="download-release-'.$release->id.'-version-error"', false);
        $saveEvent = 'eloquent.updating: '.DownloadRelease::class;
        Event::listen($saveEvent, static function (): never {
            throw new QueryException('app', 'isolated query fixture', [], new RuntimeException('Simulated DB failure.'));
        });
        $this->from($detailsUrl)->post(route('admin.downloads.release', [$release->download_resource_id, $release->id]), [
            'version' => 'v1',
            'notes' => 'Keep notes after storage failure',
        ])->assertRedirect($detailsUrl)->assertSessionHasErrors('action', errorBag: 'download-release-'.$release->id);
        Event::forget($saveEvent);
        $this->get($detailsUrl)->assertOk()->assertSee('Could not save the release. Try again.')
            ->assertSee('Keep notes after storage failure')->assertDontSee('isolated query fixture');
        $audit = AdminUserActivityEvent::query()
            ->where('activity_type', 'download.changed')->latest('id')->firstOrFail();
        $this->assertSame($release->download_resource_id, $audit->target_id);
        $this->assertSame($admin->id, $audit->actor_admin_user_id);
        $this->assertSame($release->id, $audit->context['download_release_id']);
        $this->assertSame([null], $audit->context['download_previous_values']);
        $this->assertSame(['v1'], $audit->context['download_new_values']);
        $metadata = '/api/v1/downloads/client/versions/latest';
        $versionMetadata = '/api/v1/downloads/client/versions/v1';
        config()->set('app.debug', true);
        foreach (['/api/v1/downloads/client', '/api/v1/downloads/client/versions'] as $path) {
            $this->get($path)->assertNotFound()->assertExactJson(['error' => 'not_found']);
        }
        $file = route('downloads.file', ['resourceKey' => 'client', 'version' => 'v1']);
        $this->getJson($metadata)->assertNotFound()->assertExactJson(['error' => 'not_found']);
        $this->getJson($versionMetadata)->assertNotFound()->assertExactJson(['error' => 'not_found']);
        $this->get($file)->assertNotFound();

        $upload = $started->json('id');
        $this->postJson(route('admin.downloads.finish', $upload))->assertUnprocessable();
        $chunk = UploadedFile::fake()->createWithContent('chunk', 'abcdef');
        $appendUrl = route('admin.downloads.append', $upload);
        $this->post($appendUrl, ['offset' => 0, 'chunk' => $chunk])->assertJsonPath('offset', 6);
        $this->post($appendUrl, ['offset' => 0, 'chunk' => $chunk])->assertJsonPath('offset', 6);
        $finishUrl = route('admin.downloads.finish', $upload);
        $updatingEvent = 'eloquent.updating: '.DownloadRelease::class;
        Event::listen($updatingEvent, static function (): never {
            throw new RuntimeException('Injected package metadata write failure.');
        });
        $this->postJson($finishUrl)->assertInternalServerError();
        $this->assertNull($release->refresh()->file_key);
        $this->getJson($metadata)->assertNotFound();
        Event::forget($updatingEvent);
        $this->postJson($finishUrl)->assertNoContent();
        $this->get($draftUploadUrl)->assertOk()->assertSee('Replace package');
        $previewUrl = route('admin.downloads.preview', $release->id);
        $this->get($detailsUrl)->assertOk()
            ->assertSee('href="'.e($previewUrl).'"', false)
            ->assertSeeInOrder(['Download private preview', 'Replace package']);
        $preview = $this->get($previewUrl)->assertOk();
        $this->assertStringContainsString('no-store', (string) $preview->headers->get('Cache-Control'));
        $this->get($file)->assertNotFound();

        $page = ContentEntry::query()->where('system_key', 'downloads')->sole();
        $page->forceFill(['status' => 'published', 'published_at' => now()->subMinute()])->save();
        $translation = $page->translations()->where('locale', 'en')->sole();
        $translation->forceFill([
            'body' => '<p>Before library</p><p>After library</p>',
            'download_library_position' => 1,
        ])->save();
        $this->get('/downloads')->assertOk()->assertSee('No downloads are available yet.')
            ->assertSeeInOrder(['data-sidebar-section-label', 'Server', '>Downloads</h1>'], false);
        $this->get('/pl/downloads')->assertOk()->assertDontSee('{{ downloads_component }}')
            ->assertSeeInOrder(['data-sidebar-section-label', 'Serwer', '>Pobieranie</h1>'], false);
        $this->get('/br/downloads')->assertOk()->assertDontSee('{{ downloads_component }}')
            ->assertSeeInOrder(['data-sidebar-section-label', 'Servidor', '>Arquivos para baixar</h1>'], false);

        $due = CarbonImmutable::now('UTC')->addMinutes(10)->startOfMinute();
        $publication = route('admin.downloads.publication', $release->id);
        $this->from($detailsUrl)->post($publication, ['action' => 'schedule'])
            ->assertRedirect($detailsUrl)->assertSessionHasErrors('date', errorBag: 'download-publication-'.$release->id);
        $this->get($detailsUrl)->assertOk()->assertSee('Enter a publication date and time in UTC.');
        $this->post($publication, ['action' => 'schedule', 'date' => $due->format('Y-m-d\TH:i')])
            ->assertSessionHasNoErrors();
        $this->get($detailsUrl)->assertOk()->assertSee('Delete resource')
            ->assertSee('cancel their schedules first');
        $this->travelTo($due->subSecond());
        $this->getJson($metadata)->assertNotFound();
        $this->getJson($versionMetadata)->assertNotFound()->assertExactJson(['error' => 'not_found']);
        $this->get($file)->assertNotFound();
        $this->travelTo($due);
        Livewire::test(ViewDownload::class, ['record' => $release->download_resource_id])
            ->assertActionVisible('delete')->assertActionDisabled('delete');
        $this->postJson(route('admin.downloads.start', $release->id), ['name' => 'replacement.zip', 'size' => 6])
            ->assertConflict();
        $this->get('/downloads')->assertSeeInOrder(['Before library', 'Windows client', 'After library'])
            ->assertSee('<table role="table"', false)
            ->assertDontSee('Copy checksum')->assertDontSee(hash('sha256', 'abcdef'));
        $translation->forceFill([
            'body' => '<p><strong>Choose a client</strong><br /><br />{{ downloads_component }}'
                .'<br />See you in the game!</p><p></p>',
            'download_library_position' => 0,
        ])->save();
        $this->get('/downloads')->assertSeeInOrder(
            ['<strong>Choose a client</strong>', 'Windows client', '<p>See you in the game!</p>'],
            false,
        )->assertDontSee('downloads_component');
        $translation->forceFill([
            'body' => '<p>Intro</p><p>{{ downloads_component_right }}</p><p>Alongside</p>'
                .'<p>{{ downloads_component }}</p><p>Outro</p>',
        ])->save();
        $this->get('/downloads')->assertSeeInOrder(
            ['<p>Intro</p>', '<p>Alongside</p>', 'Windows client', '<p>Outro</p>'],
            false,
        )
            ->assertDontSee('downloads_component');
        $translation->forceFill([
            'body' => '<p>Intro</p><p>{{ downloads_component_left }}</p>'
                .'<table><tbody><tr><th>Alongside</th></tr></tbody></table><p>Outro</p>',
        ])->save();
        $this->get('/downloads')->assertSeeInOrder(
            ['<p>Intro</p>', 'Windows client', 'theme-scrollbar laac-rich-table', '<th>Alongside</th>', '<p>Outro</p>'],
            false,
        );
        $response = $this->getJson($metadata)->assertOk()
            ->assertJsonPath('sha256', hash('sha256', 'abcdef'))->assertJsonPath('size_bytes', 6);
        $this->getJson($versionMetadata)->assertOk()->assertJsonPath('version', 'v1');
        $this->getJson('/api/v1/downloads/client/latest')->assertOk()->assertJsonPath('version', 'v1');
        $etag = $response->headers->get('ETag');
        $this->getJson($metadata, ['If-None-Match' => $etag])->assertStatus(304);
        $this->head($file)->assertOk()->assertHeader('Content-Length', '6');
        $this->get($file, ['Range' => 'bytes=2-'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 2-5/6');

        $this->post(route('admin.downloads.release', [1, $release->id]), [
            'version' => 'v1',
            'notes' => 'Updated release notes',
        ])->assertSessionHasNoErrors();
        $this->getJson($metadata, ['If-None-Match' => $etag])->assertOk()
            ->assertJsonPath('release_notes', 'Updated release notes');

        $second = $release->refresh()->replicate(['file_key']);
        $second->forceFill([
            'version' => 'v2',
            'version_key' => 'v2',
            'published_at' => $due->addSecond(),
            'file_key' => (string) Str::uuid(),
        ])->save();
        copy($this->root.'/objects/'.$release->refresh()->file_key, $this->root.'/objects/'.$second->file_key);
        $this->get($uploadUrl)->assertOk()->assertSeeText('Last added version v2');
        $this->travelTo($due->addSecond());
        $this->getJson($metadata)->assertJsonPath('version', 'v2');
        $this->get($file)->assertNotFound();
        $this->post($publication, ['action' => 'always'])->assertSessionHasNoErrors();
        $this->get($file)->assertOk();
        $this->post($publication, ['action' => 'inherit'])->assertSessionHasNoErrors();
        $this->post($publication, ['action' => 'pin'])->assertSessionHasNoErrors();
        $this->getJson($metadata)->assertJsonPath('version', 'v1');
        $this->getJson('/api/v1/downloads/client/versions/v2')->assertOk();

        $page->forceFill(['download_library_enabled' => false])->save();
        $this->get('/downloads')->assertOk()->assertDontSee('Windows client')->assertDontSee('downloads_component')
            ->assertSeeInOrder(['Intro', 'Alongside', 'Outro']);
        $page->forceFill(['status' => 'draft'])->save();
        $this->get('/downloads')->assertNotFound();
        $this->getJson($metadata)->assertJsonPath('version', 'v1');

        $this->from($detailsUrl)->post($publication, ['action' => 'withdraw'])->assertRedirect($detailsUrl)
            ->assertSessionHasErrors('action', errorBag: 'download-publication-'.$release->id);
        $this->post($publication, ['action' => 'withdraw', 'confirm_auto' => '1'])->assertSessionHasNoErrors();
        $this->getJson($metadata, ['If-None-Match' => $etag])->assertOk()->assertJsonPath('version', 'v2');
        $this->getJson('/api/v1/downloads/client/versions/v1', ['If-None-Match' => $etag])->assertNotFound();
        $this->get($file)->assertNotFound();
        $this->get(route('admin.downloads.preview', $release->id))->assertOk();

        $this->get($detailsUrl)->assertOk()->assertSee('Restore release');
        $this->post($publication, ['action' => 'restore'])->assertSessionHasNoErrors();
        $this->assertSame('published', $release->refresh()->status->value);
        $this->assertSame($due->toDateTimeString(), $release->getRawOriginal('published_at'));
        $this->getJson($metadata)->assertJsonPath('version', 'v2');
        $this->get($file)->assertNotFound();
        $this->post($publication, ['action' => 'always'])->assertSessionHasNoErrors();
        $this->get($file)->assertOk();

        $this->post($publication, ['action' => 'withdraw'])->assertSessionHasNoErrors();
        unlink($this->root.'/objects/'.$release->file_key);
        $this->from($detailsUrl)->post($publication, ['action' => 'restore'])->assertRedirect($detailsUrl)
            ->assertSessionHasErrors('action', errorBag: 'download-publication-'.$release->id);
        $this->get($detailsUrl)->assertOk()->assertSee('The original package is unavailable.');
        $this->assertSame('withdrawn', $release->refresh()->status->value);

        $currentPublication = route('admin.downloads.publication', $second->id);
        $this->post($currentPublication, ['action' => 'withdraw'])->assertSessionHasNoErrors();
        $this->getJson($metadata)->assertNotFound();
        $this->post($currentPublication, ['action' => 'restore'])->assertSessionHasNoErrors();
        $this->getJson($metadata)->assertOk()->assertJsonPath('version', 'v2');

        unlink($this->root.'/objects/'.$second->file_key);
        $this->getJson($metadata)->assertStatus(503)->assertJsonPath('error', 'file_unavailable');

        $this->expectException(HttpException::class);
        app(CmsPageEditor::class)->delete($admin, $page);
    }

    public function test_downloads_cms_visibility_updates_sitemap_with_only_real_translations(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $page = ContentEntry::query()->where('system_key', 'downloads')->sole();
        $legacyPath = '/pl/pages/laac-downloads-'.$page->id;
        $this->assertSame('downloads', $page->slug);
        foreach (['pl' => 'Pobieranie', 'br' => 'Arquivos para baixar'] as $locale => $title) {
            $this->assertDatabaseHas('content_entry_translations', [
                'content_entry_id' => $page->id,
                'locale' => $locale,
                'title' => $title,
                'slug' => 'downloads',
                'body' => '<p>{{ downloads_component }}</p>',
                'body_format' => 'html',
            ], 'app');
        }
        $this->get($legacyPath)->assertNotFound();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');
        $body = '<p>Intro text<br /><br />{{ downloads_component }}</p><p></p>';
        Livewire::test(EditCmsPage::class, ['record' => $page->id])
            ->assertFormSet(['translations.en.slug' => 'downloads'])
            ->assertSee('Insert downloads')
            ->fillForm(['translations.en.title' => 'Download the client', 'translations.en.body' => $body])
            ->call('save')
            ->assertHasNoFormErrors();
        $page->refresh();
        $this->assertSame('Download the client', $page->title);
        $this->assertSame($body, $page->body);
        $this->assertSame('downloads', $page->slug);
        File::ensureDirectoryExists($this->root);
        $sitemapPath = $this->root.'/sitemap.xml';
        config()->set(['content.sitemap.enabled' => true, 'content.sitemap.output_path' => $sitemapPath]);
        app(GenerateSitemap::class)->generate();
        $this->assertStringNotContainsString('/downloads', File::get($sitemapPath));

        $data = [
            'base_locale' => 'en',
            'status' => 'published',
            'translations' => [
                'en' => ['title' => 'Downloads', 'is_indexable' => true],
                'pl' => ['title' => 'Pobieranie', 'is_indexable' => true],
                'br' => ['title' => null],
            ],
        ];
        $editor = app(CmsPageEditor::class);
        $page = $editor->save($admin, $page, $data);
        $this->assertSame(['en' => 'downloads', 'pl' => 'downloads'], $page->translations
            ->sortBy('locale')->pluck('slug', 'locale')->all());
        $this->get($legacyPath)->assertMovedPermanently()->assertRedirect('/pl/downloads');
        $this->get('/pages/downloads')->assertMovedPermanently()->assertRedirect('/downloads');

        $xml = File::get($sitemapPath);
        $this->assertStringContainsString('<loc>https://laac.test/downloads</loc>', $xml);
        $this->assertStringContainsString('<loc>https://laac.test/pl/downloads</loc>', $xml);
        $this->assertStringNotContainsString('/br/downloads', $xml);
        $this->get('/pl/downloads')->assertOk()->assertSee('hreflang="pl"', false)
            ->assertDontSee('hreflang="pt-BR"', false);
        $this->get('/br/downloads')->assertOk()->assertSee('noindex, follow');

        $editor->save($admin, $page, [...$data, 'status' => 'draft']);
        $this->assertStringNotContainsString('/downloads', File::get($sitemapPath));
        $this->get('/pl/downloads')->assertNotFound();
        $this->get('/br/downloads')->assertNotFound();
        $this->get($legacyPath)->assertNotFound();

        $editor->save($admin, null, [
            ...$data,
            'translations' => ['en' => ['title' => 'Another CMS page', 'slug' => 'downloads']],
        ]);
        $editor->save($admin, $page->fresh(), $data);
        $this->get('/pages/downloads')->assertOk()->assertSee('Another CMS page');
        $this->get('/downloads')->assertOk();
    }

    public function test_release_disk_rejects_public_storage(): void
    {
        config()->set('downloads.root', storage_path('app/public/downloads'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('outside public storage');
        app(ReleaseFiles::class)->getPath((string) Str::uuid());
    }

    public function test_optional_metadata_bearer_tokens_are_resource_scoped_and_revocable(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $resource = DownloadResource::query()->create(['key' => 'client', 'name' => 'Client']);
        $other = DownloadResource::query()->create(['key' => 'other', 'name' => 'Other client']);
        $bytes = 'package';
        $fileKey = (string) Str::uuid();
        File::ensureDirectoryExists($this->root.'/objects');
        File::put($this->root.'/objects/'.$fileKey, $bytes);
        $resource->releases()->forceCreate([
            'version' => 'v1',
            'version_key' => 'v1',
            'status' => 'published',
            'published_at' => now('UTC')->subMinute(),
            'file_key' => $fileKey,
            'file_name' => 'client.zip',
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ]);
        $latest = route('downloads.api.latest', ['resourceKey' => $resource->key]);
        $version = route('downloads.api.version', ['resourceKey' => $resource->key, 'version' => 'v1']);
        $file = route('downloads.file', ['resourceKey' => $resource->key, 'version' => 'v1']);

        config()->set('downloads.api_auth', false);
        $this->getJson($latest)->assertOk();
        config()->set('downloads.api_auth', true);
        foreach ([$latest, $version, '/api/v1/downloads/client/latest'] as $endpoint) {
            $this->getJson($endpoint)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer realm="Downloads API"');
        }
        $this->getJson($latest, ['Authorization' => 'Bearer invalid'])->assertUnauthorized();
        $this->head($file)->assertOk();

        $created = $this->post(route('admin.downloads.api-tokens.store', $resource->id), ['name' => 'Updater'])
            ->assertCreated()->assertSee('API token created')
            ->assertSee('aria-label="Copy API token"', false)
            ->assertSee('data-api-token-copy-button', false)
            ->assertSee('js/download-api-token.js');
        $this->assertTrue($created->headers->hasCacheControlDirective('no-store'));
        $this->assertSame(1, preg_match('/laac_dl_[0-9a-f]{64}/', (string) $created->getContent(), $matches));
        $token = $matches[0];
        $stored = $resource->apiTokens()->sole();
        $this->assertSame(hash('sha256', $token), $stored->getRawOriginal('token_hash'));
        $this->get(DownloadResourceResource::getUrl('view', ['record' => $resource->id]))->assertOk()
            ->assertSee('Updater')->assertDontSee($token);

        $headers = ['Authorization' => 'Bearer '.$token];
        $response = $this->getJson($latest, $headers)->assertOk()
            ->assertJsonPath('version', 'v1')->assertHeader('Vary', 'Authorization');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->getJson($version, $headers)->assertOk();
        $this->getJson('/api/v1/downloads/client/latest', $headers)->assertOk();
        $this->getJson('/api/v1/downloads/other/versions/latest', $headers)->assertForbidden();
        $etag = ['If-None-Match' => (string) $response->headers->get('ETag')];
        $this->getJson($latest, $etag)->assertUnauthorized();
        $this->getJson($latest, $headers + $etag)->assertStatus(304);

        $this->delete(route('admin.downloads.api-tokens.destroy', [$other->id, $stored->id]))->assertNotFound();
        $this->delete(route('admin.downloads.api-tokens.destroy', [$resource->id, $stored->id]))->assertRedirect();
        $this->getJson($latest, $headers + $etag)->assertUnauthorized();
    }

    public function test_editor_cannot_upload_or_publish_via_direct_requests(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $role = AdminRole::query()->create(['key' => 'download-editor', 'name' => 'Download editor']);
        $role->permissions()->attach(AdminPermission::query()->whereIn('key', [
            AdminPermissionKey::AdminAccess->value,
            AdminPermissionKey::DownloadsView->value,
            AdminPermissionKey::DownloadsEdit->value,
        ])->pluck('id'));
        $editor = AdminUser::factory()->create();
        $editor->roles()->attach($role);
        $this->actingAs($editor, 'admin');
        $this->post(route('admin.downloads.resource'), ['key' => 'client', 'name' => 'Client'])
            ->assertSessionHasNoErrors();
        $this->get(DownloadResourceResource::getUrl('view', ['record' => 1]))->assertOk()
            ->assertDontSee('Generate token');
        $this->post(route('admin.downloads.api-tokens.store', 1), ['name' => 'Updater'])->assertForbidden();
        $this->post(route('admin.downloads.release', 1), ['version' => 'v1'])->assertSessionHasNoErrors();
        $release = DownloadRelease::query()->sole();
        $this->postJson(route('admin.downloads.start', $release->id), ['name' => 'client.zip', 'size' => 6])
            ->assertForbidden();
        $this->get(DownloadResourceResource::getUrl('upload'))->assertForbidden();
        $draftUploadUrl = DownloadResourceResource::getUrl('upload', [
            'resource' => $release->download_resource_id, 'release' => $release->id,
        ]);
        $this->get($draftUploadUrl)->assertForbidden();
        $this->postJson(route('admin.downloads.start-version', 1), ['name' => 'client.zip', 'size' => 6])
            ->assertForbidden();
        $this->post(route('admin.downloads.publication', $release->id), ['action' => 'publish'])->assertForbidden();
        $this->post(route('admin.downloads.publication', $release->id), ['action' => 'restore'])->assertForbidden();

        $role->permissions()->sync(AdminPermission::query()->whereIn('key', [
            AdminPermissionKey::AdminAccess->value,
            AdminPermissionKey::DownloadsView->value,
            AdminPermissionKey::DownloadsUpload->value,
        ])->pluck('id'));
        $this->actingAs($editor->refresh(), 'admin');
        $this->get($draftUploadUrl)->assertOk()->assertSee('Draft version v1');
        $this->get(DownloadResourceResource::getUrl('upload'))->assertForbidden();
        $this->postJson(route('admin.downloads.start', $release->id), ['name' => 'client.zip', 'size' => 6])
            ->assertCreated();
        $release->forceFill(['status' => 'scheduled', 'published_at' => now('UTC')->addHour()])->save();
        $this->get($draftUploadUrl)->assertNotFound();
    }

    public function test_resource_actions_create_and_edit_metadata_and_offer_direct_version_upload(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');

        Livewire::test(ListDownloads::class)
            ->callAction('create', data: ['key' => 'Bad key', 'name' => 'Client'])
            ->assertHasActionErrors(['key']);
        Livewire::test(ListDownloads::class)
            ->callAction('create', data: ['key' => 'client', 'name' => 'Client'])
            ->assertHasNoActionErrors();
        Livewire::test(ListDownloads::class)
            ->callAction('create', data: ['key' => 'client', 'name' => 'Another client'])
            ->assertHasActionErrors(['key']);
        $resource = DownloadResource::query()->sole();
        Livewire::test(ViewDownload::class, ['record' => $resource->id])
            ->mountAction('edit')
            ->assertSchemaComponentHidden('key')
            ->assertSchemaComponentVisible('resource_key')
            ->assertSchemaComponentStateSet('resource_key', 'client')
            ->setActionData(['name' => 'Windows client', 'key' => 'altered-key'])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame('Windows client', $resource->refresh()->name);
        $this->assertSame('client', $resource->key);

        $this->postJson(route('admin.downloads.start-version', $resource->id), [
            'version' => 'v2',
            'name' => 'client.zip',
            'size' => 6,
        ])->assertCreated();
        $this->assertSame(1, DownloadResource::query()->count());
        $this->assertSame('v2', $resource->releases()->sole()->version);
    }

    public function test_delete_draft_keeps_other_versions_and_detaches_the_upload(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $resource = DownloadResource::query()->create(['key' => 'client', 'name' => 'Client']);
        $started = $this->postJson(route('admin.downloads.start-version', $resource->id), [
            'version' => 'v2', 'name' => 'client.zip', 'size' => 3,
        ])->assertCreated();
        $draft = $resource->releases()->sole();
        $published = $resource->releases()->forceCreate([
            'version' => 'v1', 'version_key' => 'v1', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);
        $uploadId = $started->json('id');
        $this->get(DownloadResourceResource::getUrl('view', ['record' => $resource->id]))->assertOk()
            ->assertSee('Delete draft');
        Livewire::test(ViewDownload::class, ['record' => $resource->id])
            ->callAction('deleteDraft', arguments: ['releaseId' => $published->id])
            ->assertNotified('Could not delete the draft');
        Livewire::test(ViewDownload::class, ['record' => $resource->id])
            ->callAction('deleteDraft', arguments: ['releaseId' => $draft->id])
            ->assertNotified('Draft deleted');
        $this->assertSame($published->id, $resource->releases()->sole()->id);
        $this->assertDatabaseHas('download_uploads', ['id' => $uploadId, 'release_id' => null]);
        $this->postJson(route('admin.downloads.finish', $uploadId))->assertNotFound();
        $this->post(route('admin.downloads.release', $resource->id), ['version' => 'v2'])->assertSessionHasNoErrors();
    }

    public function test_delete_resource_removes_withdrawn_versions_files_and_tokens_and_records_the_deletion(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $started = $this->postJson(route('admin.downloads.start-version'), [
            'key' => 'client',
            'resource_name' => 'Client',
            'version' => 'v1',
            'name' => 'client.zip',
            'size' => 3,
        ])->assertCreated();
        $id = $started->json('id');
        $resource = DownloadResource::query()->sole();
        $chunk = UploadedFile::fake()->createWithContent('chunk', 'abc');
        $append = route('admin.downloads.append', $id);
        $finish = route('admin.downloads.finish', $id);
        $this->post($append, ['offset' => 0, 'chunk' => $chunk])->assertJsonPath('offset', 3);
        $this->postJson($finish)->assertNoContent();
        $release = $resource->releases()->sole();
        $publication = route('admin.downloads.publication', $release->id);
        $this->post($publication, ['action' => 'publish'])->assertSessionHasNoErrors();
        $this->post($publication, ['action' => 'withdraw'])->assertSessionHasNoErrors();
        $tokenId = $resource->apiTokens()->create(['name' => 'Launcher', 'token_hash' => hash('sha256', 'fixture')])->id;
        $files = app(ReleaseFiles::class);
        $this->assertFileExists($files->getPath($id));
        $partial = $this->postJson(route('admin.downloads.start-version', $resource->id), [
            'version' => 'v2', 'name' => 'new.zip', 'size' => 6,
        ])->assertCreated()->json('id');
        $this->post(route('admin.downloads.append', $partial), ['offset' => 0, 'chunk' => $chunk])
            ->assertJsonPath('offset', 3);
        $this->assertFileExists($files->getPath($partial, temporary: true));
        $resource->releases()->forceCreate([
            'version' => 'v3', 'version_key' => 'v3', 'file_key' => (string) Str::uuid(),
        ]);

        $withdrawn = DownloadResource::query()->create(['key' => 'previous', 'name' => 'Previous client']);
        $withdrawn->releases()->forceCreate([
            'version' => 'v1', 'version_key' => 'v1', 'status' => 'withdrawn', 'published_at' => now()->subDay(),
        ]);
        $tableDelete = TestAction::make('delete')->table($withdrawn);
        $list = Livewire::test(ListDownloads::class)
            ->assertActionVisible($tableDelete)
            ->mountAction($tableDelete)->assertActionMounted($tableDelete);
        $this->assertModelExists($withdrawn);
        $list->callMountedAction()->assertHasNoActionErrors()->assertNotified();
        $this->assertModelMissing($withdrawn);

        $details = Livewire::test(ViewDownload::class, ['record' => $resource->id])
            ->mountAction('delete')->assertActionMounted('delete');
        $this->assertModelExists($resource);
        $details->callMountedAction()->assertHasNoActionErrors()
            ->assertNotified('Resource deleted with file cleanup warnings')
            ->assertRedirect(DownloadResourceResource::getUrl());
        $this->assertFalse(DownloadRelease::query()->exists());
        $this->assertDatabaseMissing('download_resources', ['key' => 'client']);
        $this->assertDatabaseMissing('download_uploads', ['id' => $id]);
        $this->assertDatabaseMissing('download_uploads', ['id' => $partial]);
        $this->assertDatabaseMissing('download_api_tokens', ['id' => $tokenId]);
        $event = AdminUserActivityEvent::query()->where('activity_type', 'download_resource.deleted')
            ->where('target_id', $resource->id)->sole();
        $this->assertSame($admin->id, $event->actor_admin_user_id);
        $this->assertSame(['download_resource_key' => 'client', 'download_release_count' => 3], $event->context);
        $this->assertFileDoesNotExist($files->getPath($id));
        $this->assertFileDoesNotExist($files->getPath($partial, temporary: true));
        $this->post($append, ['offset' => 0, 'chunk' => $chunk])->assertNotFound();
        $this->postJson($finish)->assertNotFound();

        $this->travel(25)->hours();
        app(UploadRelease::class)->purgeExpired();
        $this->assertFileDoesNotExist($files->getPath($id));
        $this->assertFileDoesNotExist($files->getPath($id, temporary: true));
        $this->assertFalse(DB::connection('app')->table('download_uploads')->where('id', $id)->exists());
        $replacement = app(ManageReleases::class)->saveResource($admin, null, [
            'key' => 'client', 'name' => 'Replacement client',
        ]);
        $retryUpload = $this->postJson(route('admin.downloads.start-version', $replacement->id), [
            'version' => 'v1', 'name' => 'client.zip', 'size' => 3,
        ])->assertCreated()->json('id');
        config()->set('downloads.root', 'invalid-relative-path');
        $warnings = app(ManageReleases::class)->deleteResource($admin, $replacement->id);
        $this->assertModelMissing($replacement);
        $this->assertStringContainsString('could not be removed', implode(' ', $warnings));
        $this->assertDatabaseHas('download_uploads', ['id' => $retryUpload, 'release_id' => null]);
    }
}
