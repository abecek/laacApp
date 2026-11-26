<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Content\ContentCategoryEditor;
use App\Application\Content\ContentEntryEditor;
use App\Application\Content\SeoPageCatalog as SeoPageCatalogReader;
use App\Application\Content\SystemSeoPageEditor;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Content\ContentBodyFormat;
use App\Domain\Content\ContentStatus;
use App\Domain\Content\ContentType;
use App\Domain\Content\SeoPageSource;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Pages\SeoCatalog;
use App\Filament\Resources\ContentCategories\Pages\CreateContentCategory;
use App\Filament\Resources\ContentEntries\Pages\CreateContentEntry;
use App\Filament\Resources\ContentEntries\Pages\EditContentEntry;
use App\Filament\Resources\ContentEntries\Pages\ListContentEntries;
use App\Filament\Resources\SeoPages\Pages\CreateSeoPage;
use App\Filament\Resources\SeoPages\Pages\EditSeoPage;
use App\Filament\Resources\SeoPages\Pages\ListSeoPages;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentEntry;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use App\Models\Content\SeoPage;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\SeoPageSeeder;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Exceptions\MaxNestingDepthExceededException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContentEditorResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_content_permissions_are_seeded_and_protect_the_resource(): void
    {
        foreach ([
            AdminPermissionKey::ContentView,
            AdminPermissionKey::ContentCreate,
            AdminPermissionKey::ContentUpdate,
            AdminPermissionKey::ContentPublish,
            AdminPermissionKey::ContentDelete,
            AdminPermissionKey::ContentSeoView,
            AdminPermissionKey::ContentSeoUpdate,
        ] as $permission) {
            $this->assertDatabaseHas('admin_permissions', ['key' => $permission->value], 'app');
        }

        $this->actingAs($this->superAdmin(), 'admin');
        Livewire::test(ListContentEntries::class)->assertOk();

        $this->actingAs($this->adminWithPermissions([AdminPermissionKey::AdminAccess]), 'admin');
        $this->get('/admin/content-entries')->assertForbidden();
    }

    public function test_filament_creates_localized_draft_and_sanitizes_rich_html(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');

        Livewire::test(CreateContentEntry::class)
            ->fillForm($this->entryData())
            ->call('create')
            ->assertHasNoFormErrors();

        $entry = ContentEntry::query()->whereNull('system_key')->with('translations')->sole();
        $english = $entry->translations->firstWhere('locale', 'en');
        $polish = $entry->translations->firstWhere('locale', 'pl');

        $this->assertNotNull($english);
        $this->assertNotNull($polish);
        $this->assertSame(ContentStatus::Draft, $entry->status);
        $this->assertSame(ContentBodyFormat::Html, $english->body_format);
        $this->assertStringContainsString('>Safe body</p>', (string) $english->body);
        $this->assertStringContainsString('style="text-align: center"', (string) $english->body);
        $this->assertStringNotContainsString('color:', (string) $english->body);
        $this->assertStringNotContainsString('<script', (string) $english->body);
        $this->assertStringNotContainsString('onclick', (string) $english->body);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $admin->getKey(),
            'activity_type' => AdminUserActivityType::ContentEntryCreated->value,
            'target_type' => 'content_entry',
            'target_id' => $entry->getKey(),
        ], 'app');

        $audit = AdminUserActivityEvent::query()->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('Safe body', (string) json_encode($audit->context));
        $this->get('/news/editor-created-news')->assertNotFound();
    }

    public function test_editing_news_and_changelog_content_updates_parent_timestamp(): void
    {
        $admin = $this->superAdmin();
        $editor = app(ContentEntryEditor::class);

        try {
            foreach ([ContentType::News, ContentType::Changelog] as $index => $type) {
                $createdAt = Carbon::parse('2026-07-23 11:00:00')->addMinutes($index * 10);
                Carbon::setTestNow($createdAt);
                $data = $this->entryData();
                $data['type'] = $type->value;
                $entry = $editor->save($admin, null, $data);
                $originalTimestamp = $entry->updated_at;
                Carbon::setTestNow($createdAt->copy()->addMinutes(5));
                $data['translations']['en']['body'] = '<p>Updated localized content</p>';

                $saved = $editor->save($admin, $entry, $data);

                $this->assertTrue($saved->updated_at->greaterThan($originalTimestamp));
                $this->assertSame(
                    Carbon::now()->format('Y-m-d H:i:s'),
                    $saved->updated_at->format('Y-m-d H:i:s'),
                );
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_body_editor_exposes_source_action_and_applies_html_to_the_same_editor(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');
        $html = '<h2 onclick="alert(1)">Edited in source mode</h2>'
            .'<p>Shared editor state</p>';
        $rejectedHtml = $html.'<script>alert(2)</script>';

        $component = Livewire::test(CreateContentEntry::class)->fillForm($this->entryData());
        $page = $component->instance();
        assert($page instanceof CreateContentEntry);
        $editor = $page
            ->getSchema('form')
            ?->getComponent('en.content-body-editor-en', withHidden: true);

        $this->assertInstanceOf(RichEditor::class, $editor);
        $this->assertContains('table', array_merge(...$editor->getToolbarButtons()));
        $tool = $editor->getTools()[EditHtmlSourceAction::NAME] ?? null;
        $this->assertInstanceOf(RichEditorTool::class, $tool);
        $handler = (string) $tool->getJsHandler();
        $this->assertStringContainsString('getHTML()', $handler);
        $this->assertStringContainsString("locale: 'en'", $handler);
        $this->assertStringNotContainsString('schemaComponent', $handler);

        $component
            ->mountAction(EditHtmlSourceAction::NAME, [
                'html' => '<p>Safe body</p>',
                'locale' => 'en',
                'statePath' => 'translations.en.body',
            ])
            ->assertActionMounted(EditHtmlSourceAction::NAME)
            ->assertActionDataSet([
                'html' => '<p>Safe body</p>',
            ])
            ->setActionData(['html' => $rejectedHtml])
            ->callMountedAction()
            ->assertHasActionErrors(['html'])
            ->assertActionMounted(EditHtmlSourceAction::NAME)
            ->setActionData(['html' => $html])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $component->assertFormSet([
            'translations.en.body' => function (mixed $state): bool {
                $document = json_encode($state);

                return is_string($document)
                    && str_contains($document, 'Edited in source mode')
                    && str_contains($document, 'Shared editor state');
            },
        ]);
        $sourceState = $component->get('data.translations.en.body');

        $component
            ->set('data.translations.en.body', $sourceState)
            ->call('create')
            ->assertHasNoFormErrors();

        $entry = ContentEntry::query()
            ->whereNull('system_key')
            ->with('translations')
            ->sole();
        $body = $entry->translations
            ->firstWhere('locale', 'en')
            ?->body;

        $this->assertIsString($body);
        $this->assertStringContainsString('Edited in source mode', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('<script', $body);

        Livewire::test(EditContentEntry::class, ['record' => $entry->getKey()])
            ->mountAction(EditHtmlSourceAction::NAME, [
                'html' => $body,
                'locale' => 'en',
                'statePath' => 'translations.en.body',
            ])
            ->assertActionMounted(EditHtmlSourceAction::NAME)
            ->setActionData(['html' => '<p>Edited from the existing entry page</p>'])
            ->callMountedAction()
            ->assertFormSet([
                'translations.en.body' => fn (mixed $state): bool => str_contains(
                    (string) json_encode($state),
                    'Edited from the existing entry page',
                ),
            ]);
    }

    public function test_editor_handles_a_document_beyond_the_configured_nesting_limit(): void
    {
        $logPath = storage_path('logs/testing-content-editor-payload.log');
        config([
            'livewire.payload.max_nesting_depth' => 10,
            'logging.channels.content_operations.path' => $logPath,
        ]);
        Log::forgetChannel('content_operations');

        if (file_exists($logPath)) {
            unlink($logPath);
        }

        try {
            Route::post('/testing/livewire-depth-error', static function (): never {
                throw new MaxNestingDepthExceededException(
                    'data.translations.en.body.content.20.content.1.content.1.attrs',
                    10,
                );
            })->name('testing.livewire-depth-error');

            $this->withHeader('X-Livewire', 'true')
                ->post('/testing/livewire-depth-error')
                ->assertUnprocessable()
                ->assertSee('Content is nested too deeply')
                ->assertSee('Your saved content was not changed.')
                ->assertSee('id="close-livewire-error"', escape: false)
                ->assertSee("window.parent.document.getElementById('livewire-error')", escape: false)
                ->assertSee("window.parent.document.documentElement.classList.contains('dark')", escape: false)
                ->assertDontSee('Property path');

            $logContents = (string) file_get_contents($logPath);
            $this->assertStringContainsString('content_editor.payload_nesting_rejected', $logContents);
            $this->assertStringContainsString('testing.livewire-depth-error', $logContents);
            $this->assertStringNotContainsString('data.translations.en.body', $logContents);
        } finally {
            Log::forgetChannel('content_operations');

            if (file_exists($logPath)) {
                unlink($logPath);
            }
        }
    }

    public function test_body_editor_uploads_a_valid_image_and_persists_its_managed_reference(): void
    {
        $this->withoutVite();
        Storage::fake('public');
        $this->actingAs($this->superAdmin(), 'admin');
        $album = MediaAlbum::query()->create(['name' => 'Rich Editor uploads']);
        $data = $this->entryData();
        $data['status'] = ContentStatus::Published->value;
        $data['published_at'] = now()->subMinute()->format('Y-m-d H:i:s');

        $component = Livewire::test(CreateContentEntry::class)->fillForm($data);
        $page = $component->instance();
        assert($page instanceof CreateContentEntry);
        $editor = $page
            ->getSchema('form')
            ?->getComponent('en.content-body-editor-en', withHidden: true);

        $this->assertInstanceOf(RichEditor::class, $editor);
        $this->assertSame('public', $editor->getFileAttachmentsDiskName());
        $this->assertSame('content/media', $editor->getFileAttachmentsDirectory());
        $this->assertSame(
            ['image/jpeg', 'image/png', 'image/webp'],
            $editor->getFileAttachmentsAcceptedFileTypes(),
        );
        $imageTool = $editor->getTools()[EditContentImageAction::NAME] ?? null;
        $this->assertInstanceOf(RichEditorTool::class, $imageTool);
        $imageHandler = (string) $imageTool->getJsHandler();
        $this->assertStringContainsString("mountAction('editContentImage'", $imageHandler);
        $this->assertStringContainsString("getAttributes('image')", $imageHandler);
        $this->assertStringNotContainsString('$getEditorAttributes', $imageHandler);
        $this->assertStringContainsString("locale: 'en'", $imageHandler);

        $component
            ->mountAction(EditContentImageAction::NAME, [
                'editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1],
                'locale' => 'en',
                'statePath' => 'translations.en.body',
            ])
            ->assertActionMounted(EditContentImageAction::NAME)
            ->setActionData([
                'file' => UploadedFile::fake()->image('release-map.jpg', 640, 360),
                'display_name' => 'Release map',
                'album_ids' => [$album->getKey()],
                'selection_mode' => 'upload',
                'alt' => 'Map showing the new release area',
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertDispatched('run-rich-editor-commands');

        $asset = MediaAsset::query()->with('variants')->sole();
        $this->assertSame('Release map', $asset->display_name);
        $this->assertCount(1, $asset->variants);
        $this->assertTrue($asset->albums()->whereKey($album)->exists());
        $component->set('data.translations.en.body', [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [['type' => 'text', 'text' => 'Safe body']],
                ],
                [
                    'type' => 'image',
                    'attrs' => [
                        'id' => $asset->uuid,
                        'src' => Storage::disk($asset->disk)->url($asset->path),
                        'alt' => 'Map showing the new release area',
                    ],
                ],
            ],
        ]);

        $component->call('create')->assertHasNoFormErrors();

        $files = Storage::disk('public')->allFiles('content/media');
        $this->assertCount(2, $files);

        $entry = ContentEntry::query()->whereNull('system_key')->with('translations')->sole();
        $body = (string) $entry->translations->firstWhere('locale', 'en')?->body;

        $this->assertStringContainsString('<img', $body);
        $this->assertStringContainsString('alt="Map showing the new release area"', $body);
        $this->assertStringContainsString('data-id="'.$asset->uuid.'"', $body);
        $this->assertStringContainsString('/storage/'.$asset->path, $body);
        $this->get('/news/editor-created-news')
            ->assertOk()
            ->assertSee('alt="Map showing the new release area"', false)
            ->assertSee('/storage/'.$asset->path, false);
    }

    public function test_body_editor_rejects_unsupported_image_uploads_with_action_feedback(): void
    {
        Storage::fake('public');
        $this->actingAs($this->superAdmin(), 'admin');

        Livewire::test(CreateContentEntry::class)
            ->fillForm($this->entryData())
            ->mountAction(EditContentImageAction::NAME, [
                'editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1],
                'locale' => 'en',
                'statePath' => 'translations.en.body',
            ])
            ->setActionData([
                'file' => UploadedFile::fake()->create('unsafe.svg', 10, 'image/svg+xml'),
                'alt' => 'Unsafe vector',
            ])
            ->callMountedAction()
            ->assertHasActionErrors(['file'])
            ->assertActionMounted(EditContentImageAction::NAME);

        Storage::disk('public')->assertDirectoryEmpty('content/media');
    }

    #[TestWith([ContentType::News])]
    #[TestWith([ContentType::Changelog])]
    public function test_filament_publishes_content_and_public_renderer_keeps_html_safe(ContentType $type): void
    {
        $this->withoutVite();
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $data = $this->entryData();
        $data['type'] = $type->value;
        $entry = app(ContentEntryEditor::class)->save($admin, null, $data);
        $data['status'] = ContentStatus::Published->value;
        $data['published_at'] = now()->subMinute()->format('Y-m-d H:i:s');
        $data['translations']['en']['body'] .= '<table><tbody><tr><th>Change</th><td>Added</td></tr></tbody></table>';

        Livewire::test(EditContentEntry::class, ['record' => $entry->getKey()])
            ->fillForm($data)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->get("/{$type->value}/editor-created-news")
            ->assertOk()
            ->assertSee('<title>Editor news SEO</title>', false)
            ->assertSee('<meta name="description" content="English meta description">', false)
            ->assertSee('>Safe body</p>', false)
            ->assertSee('theme-scrollbar laac-rich-table', false)
            ->assertSeeInOrder(['<table', '<th', 'Change', '<td', 'Added'], false)
            ->assertDontSee('alert(2)', false)
            ->assertDontSee('onclick', false);
        $this->get("/pl/{$type->value}/wiadomosc-z-edytora")
            ->assertOk()
            ->assertSee('Wiadomość z edytora');
    }

    public function test_published_content_defaults_blank_date_to_now_and_rejects_future_date(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $data = $this->entryData();
        $data['status'] = ContentStatus::Published->value;

        Livewire::test(CreateContentEntry::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasNoFormErrors();

        $entry = ContentEntry::query()->whereNull('system_key')->sole();
        $this->assertNotNull($entry->published_at);
        $this->assertTrue($entry->published_at->between(now()->subMinute(), now()->addMinute()));

        $data['published_at'] = now()->addDay()->format('Y-m-d H:i:s');

        Livewire::test(EditContentEntry::class, ['record' => $entry->getKey()])
            ->fillForm($data)
            ->call('save')
            ->assertHasFormErrors(['published_at']);
    }

    public function test_changing_publication_time_requires_publish_permission(): void
    {
        $data = $this->entryData();
        $data['status'] = ContentStatus::Scheduled->value;
        $data['published_at'] = now()->addDay()->format('Y-m-d H:i:s');
        $entry = app(ContentEntryEditor::class)->save($this->superAdmin(), null, $data);
        $editor = $this->app->make(ContentEntryEditor::class);
        $updater = $this->adminWithPermissions([AdminPermissionKey::ContentUpdate]);

        $data['published_at'] = $entry->published_at?->format('Y-m-d H:i:s');
        $data['translations']['en']['body'] = '<p>An ordinary editorial update.</p>';
        $entry = $editor->save($updater, $entry, $data);

        $this->assertStringContainsString(
            'ordinary editorial update',
            (string) $entry->translations->firstWhere('locale', 'en')?->body,
        );

        $data['published_at'] = now()->subMinute()->format('Y-m-d H:i:s');

        try {
            $editor->save($updater, $entry, $data);
            $this->fail('Changing the publication time without content.publish should be forbidden.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_categories_are_localized_and_must_match_entry_type(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');

        Livewire::test(CreateContentCategory::class)
            ->fillForm([
                'type' => ContentType::News->value,
                'is_active' => true,
                'sort_order' => 10,
                'translations' => [
                    'en' => ['title' => 'Events', 'slug' => 'events', 'description' => null],
                    'pl' => ['title' => 'Wydarzenia', 'slug' => 'wydarzenia', 'description' => null],
                    'br' => ['title' => null, 'slug' => null, 'description' => null],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $category = ContentCategory::query()->with('translations')->sole();
        $this->assertCount(2, $category->translations);
        $this->assertSame('Wydarzenia', $category->translations->firstWhere('locale', 'pl')?->title);

        $entryData = $this->entryData();
        $entryData['type'] = ContentType::Changelog->value;
        $entryData['category_id'] = $category->getKey();

        Livewire::test(CreateContentEntry::class)
            ->fillForm($entryData)
            ->call('create')
            ->assertHasFormErrors(['category_id']);
    }

    public function test_translation_edits_touch_category_and_seo_parent_records(): void
    {
        $admin = $this->superAdmin();

        try {
            Carbon::setTestNow('2026-07-23 13:00:00');
            $categoryData = [
                'type' => ContentType::News->value,
                'is_active' => true,
                'sort_order' => 10,
                'translations' => [
                    'en' => ['title' => 'Events', 'slug' => 'events', 'description' => 'Initial'],
                    'pl' => ['title' => null, 'slug' => null, 'description' => null],
                    'br' => ['title' => null, 'slug' => null, 'description' => null],
                ],
            ];
            $categoryEditor = app(ContentCategoryEditor::class);
            $category = $categoryEditor->save($admin, null, $categoryData);
            $categoryTimestamp = $category->updated_at;
            Carbon::setTestNow('2026-07-23 13:01:00');
            $categoryData['translations']['en']['description'] = 'Updated description';
            $category = $categoryEditor->save($admin, $category, $categoryData);
            $this->assertTrue($category->updated_at->greaterThan($categoryTimestamp));

            Carbon::setTestNow('2026-07-23 13:10:00');
            $this->seed(SeoPageSeeder::class);
            $page = SeoPage::query()->where('key', 'public.home')->firstOrFail();
            $pageTimestamp = $page->updated_at;
            Carbon::setTestNow('2026-07-23 13:11:00');
            $page = app(SystemSeoPageEditor::class)->update($admin, $page, [
                'is_active' => $page->is_active,
                'is_indexable' => $page->is_indexable,
                'translations' => [
                    'en' => ['seo_title' => 'Updated home SEO', 'meta_description' => null],
                    'pl' => ['seo_title' => null, 'meta_description' => null],
                    'br' => ['seo_title' => null, 'meta_description' => null],
                ],
            ]);
            $this->assertTrue($page->updated_at->greaterThan($pageTimestamp));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_signed_preview_requires_admin_permission_and_is_never_indexable(): void
    {
        $this->withoutVite();
        $admin = $this->superAdmin();
        $entry = app(ContentEntryEditor::class)->save($admin, null, $this->entryData());
        $url = URL::temporarySignedRoute(
            'admin.content.preview',
            now()->addMinutes(10),
            ['entry' => $entry->getKey(), 'locale' => 'en'],
        );

        $this->actingAs($admin, 'admin')
            ->get($url)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Editor created news')
            ->assertSee('>Safe body</p>', false)
            ->assertDontSee('alert(2)', false)
            ->assertDontSee('onclick', false);

        $this->get(route('admin.content.preview', ['entry' => $entry, 'locale' => 'en']))
            ->assertForbidden();

        $restricted = $this->adminWithPermissions([AdminPermissionKey::AdminAccess]);
        $this->actingAs($restricted, 'admin')->get($url)->assertForbidden();
    }

    public function test_preview_action_follows_selected_translation_tab(): void
    {
        $admin = $this->superAdmin();
        $entry = app(ContentEntryEditor::class)->save($admin, null, $this->entryData());
        $this->actingAs($admin, 'admin');

        Livewire::test(EditContentEntry::class, ['record' => $entry->getKey()])
            ->set('contentLocale', 'pl')
            ->assertActionExists('preview', fn (Action $action): bool => str_ends_with(
                (string) parse_url((string) $action->getUrl(), PHP_URL_PATH),
                '/pl',
            ))
            ->set('contentLocale', 'br')
            ->assertActionDisabled('preview');
    }

    public function test_soft_deleted_content_leaves_public_reads_and_seo_catalog(): void
    {
        $admin = $this->superAdmin();
        $data = $this->entryData();
        $data['status'] = ContentStatus::Published->value;
        $data['published_at'] = now()->subMinute()->format('Y-m-d H:i:s');
        $entry = app(ContentEntryEditor::class)->save($admin, null, $data);

        app(ContentEntryEditor::class)->delete($admin, $entry);

        $this->assertSoftDeleted('content_entries', ['id' => $entry->getKey()], 'app');
        $this->get('/news/editor-created-news')->assertNotFound();

        $this->actingAs($admin, 'admin');
        Livewire::test(SeoCatalog::class)
            ->assertOk()
            ->assertDontSee('Editor created news');

        app(ContentEntryEditor::class)->restore($admin, $entry);
        $this->assertDatabaseHas('content_entries', ['id' => $entry->getKey(), 'deleted_at' => null], 'app');
    }

    public function test_system_seo_metadata_can_be_edited_without_changing_route_identity(): void
    {
        $this->withoutVite();
        $this->seed(SeoPageSeeder::class);
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $page = SeoPage::query()->where('key', 'public.news.index')->firstOrFail();

        Livewire::test(EditSeoPage::class, ['record' => $page->getKey()])
            ->fillForm([
                'is_active' => true,
                'is_indexable' => true,
                'translations' => [
                    'en' => ['seo_title' => 'Latest LAAC news', 'meta_description' => 'News description'],
                    'pl' => ['seo_title' => 'Najnowsze wiadomości LAAC', 'meta_description' => null],
                    'br' => ['seo_title' => null, 'meta_description' => null],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $page->refresh();
        $this->assertSame('news.index', $page->route_name);
        $this->assertDatabaseHas('seo_page_translations', [
            'seo_page_id' => $page->getKey(),
            'locale' => 'pl',
            'seo_title' => 'Najnowsze wiadomości LAAC',
        ], 'app');
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $admin->getKey(),
            'activity_type' => AdminUserActivityType::SeoPageUpdated->value,
            'target_type' => 'seo_page',
            'target_id' => $page->getKey(),
        ], 'app');
        $this->get('/news')
            ->assertOk()
            ->assertSee('<title>Latest LAAC news</title>', false)
            ->assertSee('<meta name="description" content="News description">', false);
        $this->get('/pl/news')
            ->assertOk()
            ->assertSee('<title>Najnowsze wiadomości LAAC</title>', false)
            ->assertSee('<meta name="description" content="News description">', false);
    }

    public function test_admin_can_create_and_confirm_deletion_of_a_manual_seo_page(): void
    {
        $this->seed(SeoPageSeeder::class);
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');

        Livewire::test(ListSeoPages::class)
            ->assertActionVisible('create');

        Livewire::test(CreateSeoPage::class)
            ->fillForm([
                'key' => 'public.client-files',
                'path' => '/client-files/',
                'is_active' => true,
                'is_indexable' => true,
                'translations' => [
                    'en' => ['seo_title' => 'Downloads', 'meta_description' => 'Download game files.'],
                    'pl' => ['seo_title' => 'Pliki do pobrania', 'meta_description' => null],
                    'br' => ['seo_title' => null, 'meta_description' => null],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $manual = SeoPage::query()->where('key', 'public.client-files')->firstOrFail();
        $system = SeoPage::query()->where('key', 'public.home')->firstOrFail();

        $this->assertSame(SeoPageSource::Manual, $manual->source);
        $this->assertSame('/client-files', $manual->path);
        $this->assertNull($manual->route_name);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $admin->getKey(),
            'activity_type' => AdminUserActivityType::SeoPageCreated->value,
            'target_type' => 'seo_page',
            'target_id' => $manual->getKey(),
        ], 'app');

        $manualUrls = collect(app(SeoPageCatalogReader::class)->indexablePages())
            ->where('sourceId', 'public.client-files')
            ->map(fn ($page): string => (string) parse_url($page->canonicalUrl, PHP_URL_PATH))
            ->values()
            ->all();
        $this->assertEqualsCanonicalizing([
            '/client-files',
            '/pl/client-files',
            '/br/client-files',
        ], $manualUrls);

        Livewire::test(ListSeoPages::class)
            ->assertTableActionHidden('delete', $system)
            ->assertTableActionVisible('delete', $manual)
            ->assertTableActionExists(
                'delete',
                fn (Action $action): bool => $action->isConfirmationRequired(),
                $manual,
            )
            ->mountTableAction('delete', $manual)
            ->assertActionMounted()
            ->callMountedTableAction();

        $this->assertDatabaseMissing('seo_pages', ['id' => $manual->getKey()], 'app');
        $this->assertDatabaseHas('seo_pages', ['id' => $system->getKey()], 'app');
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $admin->getKey(),
            'activity_type' => AdminUserActivityType::SeoPageDeleted->value,
            'target_type' => 'seo_page',
            'target_id' => $manual->getKey(),
        ], 'app');
    }

    public function test_manual_seo_page_rejects_external_and_duplicate_paths(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');
        $data = [
            'key' => 'public.client-files',
            'path' => 'https://example.com/client-files',
            'is_active' => true,
            'is_indexable' => false,
            'translations' => [
                'en' => ['seo_title' => 'Downloads', 'meta_description' => null],
                'pl' => ['seo_title' => null, 'meta_description' => null],
                'br' => ['seo_title' => null, 'meta_description' => null],
            ],
        ];

        Livewire::test(CreateSeoPage::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasFormErrors(['path']);

        $data['path'] = '/client-files';
        Livewire::test(CreateSeoPage::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasNoFormErrors();

        $data['key'] = 'public.client-downloads';
        Livewire::test(CreateSeoPage::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasFormErrors(['path']);
    }

    public function test_system_seo_visibility_settings_control_catalog_and_public_robots(): void
    {
        $this->withoutVite();
        $this->seed(SeoPageSeeder::class);
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $page = SeoPage::query()->where('key', 'public.news.index')->firstOrFail();

        Livewire::test(SeoCatalog::class)
            ->searchTable('public.news.index')
            ->assertSee('public.news.index');

        Livewire::test(EditSeoPage::class, ['record' => $page->getKey()])
            ->fillForm([
                'is_active' => true,
                'is_indexable' => false,
                'translations' => $page->translations
                    ->mapWithKeys(fn ($translation): array => [
                        $translation->locale => [
                            'seo_title' => $translation->seo_title,
                            'meta_description' => $translation->meta_description,
                        ],
                    ])
                    ->all(),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $catalog = Livewire::test(SeoCatalog::class)->searchTable('public.news.index');
        $catalogPage = $catalog->instance();
        assert($catalogPage instanceof SeoCatalog);

        $this->assertCount(0, $catalogPage->getTableRecords());
        $this->get('/news')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertDontSee('hreflang=', false);

        $page->refresh();

        Livewire::test(EditSeoPage::class, ['record' => $page->getKey()])
            ->fillForm([
                'is_active' => false,
                'is_indexable' => true,
                'translations' => $page->translations
                    ->mapWithKeys(fn ($translation): array => [
                        $translation->locale => [
                            'seo_title' => $translation->seo_title,
                            'meta_description' => $translation->meta_description,
                        ],
                    ])
                    ->all(),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->get('/news')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('rel="canonical"', false);
    }

    /** @return array<string, mixed> */
    private function entryData(): array
    {
        return [
            'type' => ContentType::News->value,
            'status' => ContentStatus::Draft->value,
            'base_locale' => 'en',
            'category_id' => null,
            'published_at' => null,
            'translations' => [
                'en' => [
                    'title' => 'Editor created news',
                    'slug' => 'editor-created-news',
                    'excerpt' => 'English excerpt',
                    'body' => '<p style="text-align: center; color: red" onclick="alert(1)">Safe body</p><script>alert(2)</script>',
                    'seo_title' => 'Editor news SEO',
                    'meta_description' => 'English meta description',
                    'is_indexable' => true,
                ],
                'pl' => [
                    'title' => 'Wiadomość z edytora',
                    'slug' => 'wiadomosc-z-edytora',
                    'excerpt' => 'Polski skrót',
                    'body' => '<p>Polska treść</p>',
                    'seo_title' => null,
                    'meta_description' => null,
                    'is_indexable' => true,
                ],
                'br' => [
                    'title' => null,
                    'slug' => null,
                    'excerpt' => null,
                    'body' => null,
                    'seo_title' => null,
                    'meta_description' => null,
                    'is_indexable' => false,
                ],
            ],
        ];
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
            'key' => 'content-test-'.str()->random(8),
            'name' => 'Content test role',
            'description' => null,
        ]);
        $role->permissions()->attach(
            AdminPermission::query()
                ->whereIn('key', array_map(fn (AdminPermissionKey $permission): string => $permission->value, $permissions))
                ->pluck('id')
                ->all(),
        );
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role);

        return $admin;
    }
}
