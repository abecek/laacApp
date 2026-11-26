<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Content\AnnouncementEditor;
use App\Application\Content\CmsPageEditor;
use App\Application\Content\NavigationItemEditor;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Content\AnnouncementTone;
use App\Domain\Content\ContentStatus;
use App\Domain\Content\ContentType;
use App\Domain\Content\NavigationAudience;
use App\Domain\Content\NavigationLinkType;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Resources\Announcements\Pages\ListAnnouncements;
use App\Filament\Resources\CmsPages\CmsPageResource;
use App\Filament\Resources\CmsPages\Pages\CreateCmsPage;
use App\Filament\Resources\CmsPages\Pages\EditCmsPage;
use App\Filament\Resources\CmsPages\Pages\ListCmsPages;
use App\Filament\Resources\NavigationItems\Pages\ListNavigationItems;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\Content\ContentEntry;
use App\Models\Content\NavigationItem;
use App\Models\Content\NavigationMenu;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\NavigationMenuSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminContentManagementTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AdminRoleSeeder::class, NavigationMenuSeeder::class]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = AdminUser::factory()->create();
        $this->admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );
    }

    public function test_content_management_permissions_and_navigation_regions_are_seeded_idempotently(): void
    {
        foreach ([
            AdminPermissionKey::ContentPagesView,
            AdminPermissionKey::ContentPagesCreate,
            AdminPermissionKey::ContentPagesUpdate,
            AdminPermissionKey::ContentPagesPublish,
            AdminPermissionKey::ContentPagesDelete,
            AdminPermissionKey::NavigationView,
            AdminPermissionKey::NavigationUpdate,
            AdminPermissionKey::AnnouncementsView,
            AdminPermissionKey::AnnouncementsCreate,
            AdminPermissionKey::AnnouncementsUpdate,
            AdminPermissionKey::AnnouncementsPublish,
            AdminPermissionKey::AnnouncementsDelete,
        ] as $permission) {
            $this->assertDatabaseHas('admin_permissions', ['key' => $permission->value], 'app');
        }

        $this->seed(NavigationMenuSeeder::class);
        $this->assertSame(3, NavigationMenu::query()->count());

        $this->actingAs($this->admin, 'admin');
        Livewire::test(ListCmsPages::class)->assertOk();
        Livewire::test(ListNavigationItems::class)->assertOk();
        Livewire::test(ListAnnouncements::class)->assertOk();
    }

    public function test_filament_creates_a_sanitized_cms_page_with_safe_audit_context(): void
    {
        $this->actingAs($this->admin, 'admin');

        Livewire::test(CreateCmsPage::class)
            ->fillForm($this->pageData())
            ->call('create')
            ->assertHasNoFormErrors();

        $page = ContentEntry::query()->whereNull('system_key')->with('translations')->sole();
        $translation = $page->translations->sole();
        $this->assertSame(ContentType::Page, $page->type);
        $this->assertNull($page->category_id);
        $this->assertStringContainsString('<p>Visible page body</p>', (string) $translation->body);
        $this->assertStringNotContainsString('<script', (string) $translation->body);

        $audit = AdminUserActivityEvent::query()->latest('id')->firstOrFail();
        $this->assertSame(AdminUserActivityType::ContentEntryCreated, $audit->activity_type);
        $this->assertStringNotContainsString('Visible page body', (string) json_encode($audit->context));
    }

    public function test_cms_page_permissions_are_separate_from_news_and_changelog_permissions(): void
    {
        $editor = app(CmsPageEditor::class);
        $data = $this->pageData();
        $contentAdmin = $this->adminWithPermissions([
            AdminPermissionKey::ContentView,
            AdminPermissionKey::ContentCreate,
            AdminPermissionKey::ContentUpdate,
            AdminPermissionKey::ContentPublish,
            AdminPermissionKey::ContentDelete,
        ]);

        try {
            $editor->save($contentAdmin, null, $data);
            $this->fail('General content permissions created a CMS Page.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $creator = $this->adminWithPermissions([AdminPermissionKey::ContentPagesCreate]);
        $page = $editor->save($creator, null, $data);
        $this->assertSame(ContentStatus::Draft, $page->status);

        try {
            $editor->delete($contentAdmin, $page);
            $this->fail('General content permissions deleted a CMS Page.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $updater = $this->adminWithPermissions([AdminPermissionKey::ContentPagesUpdate]);
        $data['translations']['en']['body'] = '<p>Updated CMS Page.</p>';
        $page = $editor->save($updater, $page, $data);
        $this->assertStringContainsString('Updated CMS Page', (string) $page->translations->sole()->body);

        $data['status'] = ContentStatus::Published->value;
        try {
            $editor->save($updater, $page, $data);
            $this->fail('A CMS Page was published without its dedicated publish permission.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $publisher = $this->adminWithPermissions([
            AdminPermissionKey::ContentPagesUpdate,
            AdminPermissionKey::ContentPagesPublish,
        ]);
        $page = $editor->save($publisher, $page, $data);
        $this->assertSame(ContentStatus::Published, $page->status);

        $deleter = $this->adminWithPermissions([AdminPermissionKey::ContentPagesDelete]);
        $editor->delete($deleter, $page);
        $this->assertSoftDeleted($page);
    }

    public function test_cms_page_tables_survive_source_editing_preview_and_publication(): void
    {
        $this->withoutVite();
        $this->actingAs($this->admin, 'admin');
        $html = '<table><tbody><tr><th colspan="2"><p>Server rates</p></th></tr>'
            .'<tr><td><p>Experience</p></td><td><p>3x</p></td></tr></tbody></table>';

        $component = Livewire::test(CreateCmsPage::class)->fillForm($this->pageData());
        assert($component->instance() instanceof CreateCmsPage);
        $editor = $component->instance()->getSchema('form')
            ?->getComponent('en.content-body-editor-en', withHidden: true);
        $this->assertInstanceOf(RichEditor::class, $editor);
        $this->assertContains('table', array_merge(...$editor->getToolbarButtons()));

        $component->mountAction(EditHtmlSourceAction::NAME, [
            'html' => '<p>Initial text</p>',
            'locale' => 'en',
            'statePath' => 'translations.en.body',
        ])->setActionData(['html' => $html])->callMountedAction()->assertHasNoActionErrors();
        $component->call('create')->assertHasNoFormErrors();

        $page = ContentEntry::query()->whereNull('system_key')->sole();
        $stored = (string) $page->translations()->sole()->body;
        $this->assertStringContainsString('<table', $stored);
        $this->assertStringContainsString('colspan="2"', $stored);
        $this->assertStringNotContainsString('laac-rich-table', $stored);

        $preview = URL::temporarySignedRoute('admin.content.preview', now()->addMinutes(10), [
            'entry' => $page->getKey(),
            'locale' => 'en',
        ]);
        $this->get($preview)->assertOk()->assertSee('theme-scrollbar laac-rich-table', false)
            ->assertSee('tabindex="0" role="region" aria-label="Scrollable table"', false)
            ->assertSeeInOrder(['<table', 'Server rates', 'Experience', '3x'], false);

        Livewire::test(EditCmsPage::class, ['record' => $page->getKey()])
            ->assertFormSet(['translations.en.body' => fn (mixed $body): bool => str_contains(
                (string) json_encode($body),
                'Server rates',
            )])
            ->fillForm(['status' => ContentStatus::Published->value])
            ->call('save')->assertHasNoFormErrors();

        $this->get('/pages/about-laac')->assertOk()->assertSee('theme-scrollbar laac-rich-table', false)
            ->assertSeeInOrder(['<table', 'Server rates', 'Experience', '3x'], false);
    }

    public function test_cms_page_resource_and_preview_require_dedicated_view_permission(): void
    {
        $page = app(CmsPageEditor::class)->save($this->admin, null, $this->pageData());
        $contentViewer = $this->adminWithPermissions([AdminPermissionKey::ContentView]);
        $this->actingAs($contentViewer, 'admin');
        $this->assertFalse(CmsPageResource::canAccess());

        $previewUrl = URL::temporarySignedRoute(
            'admin.content.preview',
            now()->addMinutes(10),
            ['entry' => $page->getKey(), 'locale' => 'en'],
        );
        $this->get($previewUrl)->assertForbidden();

        $pageViewer = $this->adminWithPermissions([AdminPermissionKey::ContentPagesView]);
        $this->actingAs($pageViewer, 'admin');
        $this->assertTrue(CmsPageResource::canAccess());
        $this->withoutVite();
        $this->get($previewUrl)->assertOk();
    }

    public function test_translation_edits_touch_cms_navigation_and_announcement_records(): void
    {
        try {
            Carbon::setTestNow('2026-07-23 12:00:00');
            $pageData = $this->pageData();
            $pageEditor = app(CmsPageEditor::class);
            $page = $pageEditor->save($this->admin, null, $pageData);
            $pageTimestamp = $page->updated_at;
            Carbon::setTestNow('2026-07-23 12:01:00');
            $pageData['translations']['en']['body'] = '<p>Updated CMS body</p>';
            $page = $pageEditor->save($this->admin, $page, $pageData);
            $this->assertTrue($page->updated_at->greaterThan($pageTimestamp));

            Carbon::setTestNow('2026-07-23 12:10:00');
            $menu = NavigationMenu::query()->where('key', 'topbar')->firstOrFail();
            $navigationData = $this->navigationData($menu);
            $navigationEditor = app(NavigationItemEditor::class);
            $item = $navigationEditor->save($this->admin, null, $navigationData);
            $itemTimestamp = $item->updated_at;
            Carbon::setTestNow('2026-07-23 12:11:00');
            $navigationData['translations']['en']['label'] = 'Updated label';
            $item = $navigationEditor->save($this->admin, $item, $navigationData);
            $this->assertTrue($item->updated_at->greaterThan($itemTimestamp));

            Carbon::setTestNow('2026-07-23 12:20:00');
            $announcementData = [
                'tone' => AnnouncementTone::Info->value,
                'external_url' => null,
                'is_dismissible' => true,
                'is_active' => false,
                'starts_at' => null,
                'ends_at' => null,
                'translations' => ['en' => [
                    'title' => 'Status',
                    'message' => 'Initial message',
                    'link_label' => null,
                ]],
            ];
            $announcementEditor = app(AnnouncementEditor::class);
            $announcement = $announcementEditor->save($this->admin, null, $announcementData);
            $announcementTimestamp = $announcement->updated_at;
            Carbon::setTestNow('2026-07-23 12:21:00');
            $announcementData['translations']['en']['message'] = 'Updated message';
            $announcement = $announcementEditor->save($this->admin, $announcement, $announcementData);
            $this->assertTrue($announcement->updated_at->greaterThan($announcementTimestamp));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_navigation_editor_validates_targets_groups_and_records_safe_audit(): void
    {
        $menu = NavigationMenu::query()->where('key', 'topbar')->firstOrFail();
        $editor = app(NavigationItemEditor::class);
        $parent = $editor->save($this->admin, null, $this->navigationData($menu, [
            'route_name' => 'home',
            'translations' => ['en' => ['label' => 'Start']],
        ]));

        $child = $editor->save($this->admin, null, $this->navigationData($menu, [
            'parent_id' => $parent->getKey(),
            'route_name' => 'news.index',
            'translations' => ['en' => ['label' => 'News']],
        ]));
        $this->assertSame($parent->getKey(), $child->parent_id);

        try {
            $editor->save($this->admin, null, $this->navigationData($menu, [
                'link_type' => NavigationLinkType::ExternalUrl->value,
                'route_name' => null,
                'external_url' => 'javascript:alert(1)',
            ]));
            $this->fail('An unsafe external URL was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('external_url', $exception->errors());
        }

        $audit = AdminUserActivityEvent::query()
            ->where('activity_type', AdminUserActivityType::NavigationItemCreated->value)
            ->latest('id')
            ->firstOrFail();
        $this->assertStringNotContainsString('javascript:', (string) json_encode($audit->context));
    }

    public function test_navigation_table_reordering_is_authorized_audited_and_persisted(): void
    {
        $menu = NavigationMenu::query()->where('key', 'footer')->firstOrFail();
        $editor = app(NavigationItemEditor::class);
        $first = $editor->save($this->admin, null, $this->navigationData($menu, [
            'route_name' => 'home',
            'sort_order' => 1,
            'translations' => ['en' => ['label' => 'First']],
        ]));
        $second = $editor->save($this->admin, null, $this->navigationData($menu, [
            'route_name' => 'news.index',
            'sort_order' => 2,
            'translations' => ['en' => ['label' => 'Second']],
        ]));
        $this->actingAs($this->admin, 'admin');

        Livewire::test(ListNavigationItems::class)
            ->call('reorderTable', [$second->getKey(), $first->getKey()]);

        $this->assertSame(1, $second->fresh()->sort_order);
        $this->assertSame(2, $first->fresh()->sort_order);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'activity_type' => AdminUserActivityType::NavigationItemsReordered->value,
            'target_type' => 'navigation_menu',
        ], 'app');
    }

    public function test_announcement_editor_enforces_publish_permission_and_time_window(): void
    {
        $data = [
            'tone' => AnnouncementTone::Warning->value,
            'external_url' => 'https://example.com/status',
            'is_dismissible' => true,
            'is_active' => true,
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
            'translations' => ['en' => [
                'title' => 'Maintenance',
                'message' => 'A short maintenance window is planned.',
                'link_label' => 'Details',
            ]],
        ];
        $limitedAdmin = $this->adminWithPermissions([
            AdminPermissionKey::AnnouncementsCreate,
            AdminPermissionKey::AnnouncementsUpdate,
        ]);
        $this->expectPublishForbidden($limitedAdmin, $data);

        $announcement = app(AnnouncementEditor::class)->save($this->admin, null, $data);

        $this->withoutVite();
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Maintenance')
            ->assertSee('A short maintenance window is planned.')
            ->assertSee('https://example.com/status', false);

        $announcement->update(['ends_at' => now()->subSecond()]);
        $this->get(route('home'))->assertDontSee('A short maintenance window is planned.');
    }

    /** @param array<string, mixed> $data */
    private function expectPublishForbidden(AdminUser $admin, array $data): void
    {
        try {
            app(AnnouncementEditor::class)->save($admin, null, $data);
            $this->fail('An announcement was activated without publish permission.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    /** @return array<string, mixed> */
    private function pageData(): array
    {
        return [
            'status' => ContentStatus::Draft->value,
            'base_locale' => 'en',
            'published_at' => null,
            'translations' => [
                'en' => [
                    'title' => 'About LAAC',
                    'slug' => 'about-laac',
                    'body' => '<p>Visible page body</p><script>alert(1)</script>',
                    'seo_title' => null,
                    'meta_description' => null,
                    'is_indexable' => true,
                ],
                'pl' => [],
                'br' => [],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function navigationData(NavigationMenu $menu, array $overrides = []): array
    {
        return [
            'key' => 'test.item.'.strtolower(str()->random(8)),
            'navigation_menu_id' => $menu->getKey(),
            'parent_id' => null,
            'link_type' => NavigationLinkType::SystemRoute->value,
            'content_entry_id' => null,
            'route_name' => 'home',
            'external_url' => null,
            'audience' => NavigationAudience::Everyone->value,
            'open_in_new_tab' => false,
            'is_active' => true,
            'sort_order' => NavigationItem::query()->count(),
            'translations' => ['en' => ['label' => 'Navigation item']],
            ...$overrides,
        ];
    }

    /** @param list<AdminPermissionKey> $permissions */
    private function adminWithPermissions(array $permissions): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'content-management-'.str()->random(8),
            'name' => 'Admin content management test role',
        ]);
        $role->permissions()->attach(AdminPermission::query()
            ->whereIn('key', array_map(
                fn (AdminPermissionKey $permission): string => $permission->value,
                $permissions,
            ))
            ->pluck('id'));
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role);

        return $admin;
    }
}
