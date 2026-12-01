<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Content\NavigationItemEditor;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Content\ContentBodyFormat;
use App\Domain\Content\ContentStatus;
use App\Domain\Content\ContentType;
use App\Domain\Content\NavigationAudience;
use App\Domain\Content\NavigationLinkType;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\Content\ContentEntry;
use App\Models\Content\NavigationItem;
use App\Models\Content\NavigationMenu;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\NavigationMenuSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(NavigationMenuSeeder::class);
        $this->withoutVite();
    }

    public function test_harbor_inherits_the_login_form_and_keeps_account_actions_in_the_topbar_on_mobile(): void
    {
        config(['themes.public.active' => 'harbor']);

        $response = $this->get(route('login.show'))
            ->assertOk()
            ->assertSee('data-public-theme="harbor"', false)
            ->assertSee('harbor-content')
            ->assertSee('type="password"', false);

        $xpath = $this->mobileMenuXPath($response->getContent() ?: '');
        $mobileLogin = '//*[@id="public-mobile-navigation"]//a[@aria-current="page" and normalize-space(.)="Login"]';
        $this->assertSame(1.0, $xpath->evaluate('count('.$mobileLogin.')'));
        $this->assertSame(1.0, $xpath->evaluate('count(//main/aside)'));
        $this->assertSame(1.0, $xpath->evaluate('count(//nav)'));
    }

    public function test_harbor_topbar_uses_filtered_localized_sections_and_keeps_other_configured_links(): void
    {
        config([
            'themes.public.active' => 'harbor',
            'content.public.changelog_enabled' => false,
            'gallery.enabled' => false,
            'game-guilds.enabled' => false,
            'game-houses.enabled' => false,
        ]);

        $sidebar = NavigationMenu::query()->where('key', 'sidebar')->sole();
        $library = $sidebar->sections()->create([
            'labels' => ['en' => 'Library', 'pl' => 'Biblioteka'],
            'sort_order' => 40,
            'is_active' => true,
        ]);
        $footer = NavigationMenu::query()->where('key', 'footer')->sole();
        $this->item($footer, 'server.rules', NavigationAudience::Everyone, 10, 'Rules shortcut', 'Zasady serwera');
        $menu = NavigationMenu::query()->where('key', 'topbar')->sole();
        $parent = $this->item($menu, 'home', NavigationAudience::Everyone, 50, 'Community', 'Społeczność');
        $child = $this->item($menu, 'news.index', NavigationAudience::Everyone, 10, 'News shortcut', 'Skrót');
        $child->update(['parent_id' => $parent->id]);
        $this->item($sidebar, 'account.dashboard', NavigationAudience::Authenticated, 30, 'Profile', 'Profil gracza')
            ->update(['navigation_section_id' => $library->id]);

        $response = $this->get('/pl')->assertOk()->assertDontSee('Biblioteka')
            ->assertDontSee('href="https://laac.test/pl/changelog"', false)
            ->assertDontSee('href="https://laac.test/pl/houses"', false)
            ->assertDontSee('href="https://laac.test/pl/downloads"', false)
            ->assertDontSee('data-gallery-sidebar', false);
        $xpath = $this->mobileMenuXPath($response->getContent() ?: '');
        $desktop = '//*[@data-harbor-desktop-nav]';
        $contentLinks = $desktop.'//details[summary[normalize-space(.)="Treści"]]//a';
        $this->assertSame('Aktualności', $xpath->evaluate('normalize-space('.$contentLinks.')'));
        $this->assertSame(1.0, $xpath->evaluate('count('.$contentLinks.'[@href="https://laac.test/pl/news"])'));
        $children = $desktop.'//details[summary[normalize-space(.)="Społeczność"]]//a';
        $this->assertSame(2.0, $xpath->evaluate('count('.$children.')'));
        $this->assertSame(1.0, $xpath->evaluate('count('.$desktop.'//a[normalize-space(.)="Zasady serwera"])'));
        $this->assertSame(0.0, $xpath->evaluate('count(//footer//nav)'));

        $this->actingAs(User::factory()->create());
        $this->get('/pl')->assertOk()->assertSee('Biblioteka')->assertSee('Profil gracza')
            ->assertSee('action="https://laac.test/pl/logout"', false);
    }

    public function test_default_navigation_has_no_placeholder_links_or_empty_library_section(): void
    {
        $response = $this->get(route('home'))->assertOk();
        $xpath = $this->mobileMenuXPath($response->getContent() ?: '');

        $this->assertSame(0.0, $xpath->evaluate('count(//nav//a[@href="#" and normalize-space(.)="Community"])'));
        $this->assertSame(0.0, $xpath->evaluate('count(//h3[normalize-space(.)="Library"])'));
        foreach (['Server Info', 'Spells', 'Creatures', 'FAQ'] as $label) {
            $this->assertSame(0.0, $xpath->evaluate('count(//a[@href="#" and normalize-space(.)="'.$label.'"])'));
        }
    }

    public function test_downloads_sidebar_and_default_menu_follow_page_visibility(): void
    {
        $page = ContentEntry::query()->where('system_key', 'downloads')->sole();
        $link = 'href="'.route('downloads.index').'"';
        $this->get(route('home'))->assertOk()
            ->assertDontSee('Download box placeholder')
            ->assertDontSee($link, false);
        $this->get('/downloads')->assertNotFound();

        $page->update(['status' => ContentStatus::Published, 'published_at' => now()->subMinute()]);
        $html = $this->get(route('home'))->assertOk()->assertDontSee('Download box placeholder')->getContent();
        $xpath = $this->mobileMenuXPath($html ?: '');
        $target = '@href="'.route('downloads.index').'"';
        $this->assertSame(1.0, $xpath->evaluate('count(//aside//a['.$target.'])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//*[@data-mobile-topbar-links]//a['.$target.'])'));
    }

    public function test_public_menus_hide_and_restore_changelog_links_with_a_warm_cache(): void
    {
        config(['content.public.changelog_enabled' => true]);
        $footer = NavigationMenu::query()->where('key', 'footer')->firstOrFail();
        $localLink = url('/pl/changelog/release-notes');
        $otherLink = 'https://other.example/changelog';
        foreach ([$localLink => 'Local Release Notes', $otherLink => 'External Release Notes'] as $url => $label) {
            $item = $footer->items()->create([
                'key' => str($label)->slug()->toString(),
                'link_type' => NavigationLinkType::ExternalUrl,
                'external_url' => $url,
                'audience' => NavigationAudience::Everyone,
                'is_active' => true,
            ]);
            $item->translations()->create(['locale' => 'en', 'label' => $label]);
        }

        $target = 'href="'.url('/pl/changelog').'"';
        $html = $this->get('/pl')->assertOk()->assertSee('href="'.$localLink.'"', false)->getContent();
        $xpath = $this->mobileMenuXPath($html ?: '');
        $this->assertSame(1.0, $xpath->evaluate('count(//aside//a[@'.$target.'])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//*[@id="public-mobile-navigation"]//a[@'.$target.'])'));

        config(['content.public.changelog_enabled' => false]);
        $this->get('/pl')->assertOk()->assertDontSee($target, false)
            ->assertDontSee('href="'.$localLink.'"', false)->assertSee('href="'.$otherLink.'"', false);

        config(['content.public.changelog_enabled' => true]);
        $this->get('/pl')->assertOk()->assertSee($target, false)->assertSee('href="'.$localLink.'"', false);
    }

    public function test_cached_downloads_menu_tracks_the_publication_boundary(): void
    {
        $menu = NavigationMenu::query()->where('key', 'topbar')->firstOrFail();
        $this->item($menu, 'downloads.index', NavigationAudience::Everyone, 10, 'Get the client', 'Pobierz klienta');
        $page = ContentEntry::query()->where('system_key', 'downloads')->sole();
        $due = now()->addMinute()->startOfSecond();
        $page->update(['status' => ContentStatus::Scheduled, 'published_at' => $due]);

        $this->travelTo($due->copy()->subSecond());
        $this->get(route('home'))->assertOk()->assertDontSee('Get the client');
        $this->get('/downloads')->assertNotFound();

        $this->travelTo($due);
        $this->get(route('home'))->assertOk()->assertSee('Get the client');
        $this->get('/downloads')->assertOk();

        $page->update(['status' => ContentStatus::Draft]);
        $this->get(route('home'))->assertOk()->assertDontSee('Get the client');
        $this->get('/downloads')->assertNotFound();
    }

    public function test_public_layout_gives_content_the_space_saved_by_narrower_desktop_sidebars(): void
    {
        foreach ([route('home'), route('houses.index')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('lg:grid-cols-[15.3425rem_minmax(0,1fr)_16.245rem]', false)
                ->assertDontSee('lg:grid-cols-[17rem_minmax(0,1fr)_18rem]', false);
        }
    }

    public function test_houses_appears_once_at_the_end_of_each_world_menu_and_disappears_when_disabled(): void
    {
        config()->set('game-houses.enabled', true);
        $response = $this->get(route('home'))->assertOk();
        $xpath = $this->mobileMenuXPath($response->getContent() ?: '');
        $menus = $xpath->query('//h3[normalize-space(.)="World"]/following-sibling::ul[1]');
        $this->assertNotFalse($menus);
        $this->assertSame(2, $menus->length);
        foreach ($menus as $menu) {
            $this->assertSame(1.0, $xpath->evaluate('count(li/a[normalize-space(.)="Houses"])', $menu));
            $this->assertSame(route('houses.index'), $xpath->evaluate('string(li[last()]/a/@href)', $menu));
        }
        config()->set('game-houses.enabled', false);
        $response = $this->get(route('home'))->assertOk();
        $xpath = $this->mobileMenuXPath($response->getContent() ?: '');
        $this->assertSame(0.0, $xpath->evaluate('count(//a[normalize-space(.)="Houses"])'));
    }

    public function test_page_section_label_follows_the_visible_sidebar_section(): void
    {
        config()->set('game-guilds.enabled', true);
        foreach (['/characters/deaths', '/guilds'] as $url) {
            $response = $this->get($url)->assertOk();
            $xpath = $this->mobileMenuXPath($response->getContent() ?: '');
            $this->assertSame('World', $xpath->evaluate('normalize-space(//main//p[@data-sidebar-section-label])'));
            $response->assertDontSee('>Community</p>', false);
        }

        $sidebar = NavigationMenu::query()->where('key', 'sidebar')->sole();
        $guilds = $sidebar->items()->where('route_name', 'guilds.index')->sole();
        $section = $sidebar->sections()->create([
            'labels' => ['en' => 'Groups', 'pl' => 'Grupy'], 'sort_order' => 40, 'is_active' => true,
        ]);
        $guilds->update(['navigation_section_id' => $section->id]);
        Cache::clear();
        $response = $this->get('/pl/guilds?page=2')->assertOk();
        $xpath = $this->mobileMenuXPath($response->getContent() ?: '');
        $this->assertSame('Grupy', $xpath->evaluate('normalize-space(//main//p[@data-sidebar-section-label])'));

        $guilds->update(['navigation_section_id' => null]);
        Cache::clear();
        $this->get('/guilds')->assertOk()->assertDontSee('data-sidebar-section-label', false)
            ->assertDontSee('>Community</p>', false);
    }

    public function test_navigation_respects_order_grouping_locales_audience_and_safe_new_tabs(): void
    {
        $menu = NavigationMenu::query()->where('key', 'topbar')->firstOrFail();
        $parent = $this->item($menu, 'home', NavigationAudience::Everyone, 20, 'Community', 'Społeczność');
        $child = $this->item($menu, 'news.index', NavigationAudience::Everyone, 10, 'News', 'Aktualności');
        $child->update(['parent_id' => $parent->getKey()]);
        $this->item($menu, 'register.show', NavigationAudience::Guest, 10, 'Join', 'Dołącz');
        $this->item($menu, 'account.dashboard', NavigationAudience::Authenticated, 30, 'Account', 'Konto');

        $external = NavigationItem::query()->create([
            'key' => 'topbar.forum',
            'navigation_menu_id' => $menu->getKey(),
            'link_type' => NavigationLinkType::ExternalUrl,
            'external_url' => 'https://example.com/community',
            'audience' => NavigationAudience::Everyone,
            'open_in_new_tab' => true,
            'is_active' => true,
            'sort_order' => 40,
        ]);
        $external->translations()->create(['locale' => 'en', 'label' => 'Forum']);

        Cache::clear();
        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder(['Join', 'Community', 'News', 'Forum'])
            ->assertDontSee('>Account</a>', false)
            ->assertSee('target="_blank" rel="noopener noreferrer"', false);

        $this->get(route('localized.home', ['locale' => 'pl']))
            ->assertOk()
            ->assertSee('Społeczność')
            ->assertSee('Aktualności');

        $this->actingAs(User::factory()->create());
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Account')
            ->assertDontSee('>Join</a>', false);
    }

    public function test_navigation_hides_draft_cms_pages_and_uses_the_real_localized_slug(): void
    {
        $menu = NavigationMenu::query()->where('key', 'sidebar')->firstOrFail();
        $parent = $menu->items()->where('route_name', 'news.index')->sole();
        $page = ContentEntry::query()->create([
            'type' => ContentType::Page,
            'status' => ContentStatus::Draft,
            'base_locale' => 'en',
            'title' => 'About',
            'slug' => 'about',
            'body' => '<p>About page</p>',
        ]);
        $page->translations()->create([
            'locale' => 'pl',
            'route_scope' => ContentType::Page->value,
            'title' => 'O nas',
            'slug' => 'o-nas',
            'body' => '<p>O nas</p>',
            'body_format' => ContentBodyFormat::Html,
            'is_indexable' => true,
        ]);
        $item = NavigationItem::query()->create([
            'key' => 'sidebar.about',
            'navigation_menu_id' => $menu->getKey(),
            'navigation_section_id' => $parent->navigation_section_id,
            'parent_id' => $parent->id,
            'link_type' => NavigationLinkType::CmsPage,
            'content_entry_id' => $page->getKey(),
            'audience' => NavigationAudience::Everyone,
            'is_active' => true,
            'sort_order' => 10,
        ]);
        $item->translations()->createMany([
            ['locale' => 'en', 'label' => 'About page'],
            ['locale' => 'pl', 'label' => 'O nas'],
        ]);

        Cache::clear();
        $this->get(route('home'))->assertDontSee('About page');

        $page->update(['status' => ContentStatus::Published, 'published_at' => now()->subMinute()]);
        Cache::clear();
        $this->get(route('localized.home', ['locale' => 'pl']))
            ->assertOk()
            ->assertSee('O nas')
            ->assertSee('/pl/pages/o-nas', false);
        $response = $this->get('/pl/pages/o-nas')->assertOk();
        $xpath = $this->mobileMenuXPath($response->getContent() ?: '');
        $this->assertSame('Treści', $xpath->evaluate('normalize-space(//main//p[@data-sidebar-section-label])'));
    }

    public function test_editor_invalidates_cached_navigation_after_a_change(): void
    {
        $menu = NavigationMenu::query()->where('key', 'footer')->firstOrFail();
        $this->get(route('home'))->assertDontSee('Fresh cached link');
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );

        app(NavigationItemEditor::class)->save($admin, null, [
            'navigation_menu_id' => $menu->getKey(),
            'key' => 'footer.cached-link',
            'parent_id' => null,
            'link_type' => NavigationLinkType::SystemRoute->value,
            'content_entry_id' => null,
            'route_name' => 'home',
            'external_url' => null,
            'audience' => NavigationAudience::Everyone->value,
            'open_in_new_tab' => false,
            'is_active' => true,
            'sort_order' => 1,
            'translations' => ['en' => ['label' => 'Fresh cached link']],
        ]);

        $this->get(route('home'))->assertSee('Fresh cached link');
    }

    public function test_mobile_menu_and_back_to_top_are_shared_and_localized(): void
    {
        $menu = NavigationMenu::query()->where('key', 'topbar')->firstOrFail();
        $this->item($menu, 'news.index', NavigationAudience::Everyone, 10, 'News', 'Aktualności');

        $response = $this->get('/pl/characters/online')->assertOk()
            ->assertSee('id="public-page-top"', false)
            ->assertSee('href="#public-page-top"', false)
            ->assertSee('aria-label="Wróć na górę"', false);
        $guestMenu = $this->mobileMenuXPath($response->getContent() ?: '');
        $this->assertSame(1.0, $guestMenu->evaluate('count(//details[@id="public-mobile-navigation"][not(@open)])'));
        $this->assertSame(1.0, $guestMenu->evaluate('count(//*[@data-mobile-topbar-links]//a[
            @href="https://laac.test/pl/news"
        ])'));
        $this->assertSame(1.0, $guestMenu->evaluate('count(//details[@id="public-mobile-navigation"]//a[
            @href="https://laac.test/pl/login"
        ])'));

        $this->actingAs(User::factory()->create());
        $response = $this->get('/br/news')->assertOk()->assertSee('aria-label="Voltar ao topo"', false);
        $accountMenu = $this->mobileMenuXPath($response->getContent() ?: '');
        $this->assertSame(1.0, $accountMenu->evaluate('count(//details[@id="public-mobile-navigation"]//form[
            @action="https://laac.test/br/logout" and @method="POST"
        ])'));
    }

    /** Inspect the mobile disclosure rather than matching a duplicate link in the desktop sidebar. */
    private function mobileMenuXPath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $this->assertTrue($document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET));

        return new DOMXPath($document);
    }

    private function item(
        NavigationMenu $menu,
        string $routeName,
        NavigationAudience $audience,
        int $order,
        string $englishLabel,
        string $polishLabel,
    ): NavigationItem {
        $item = NavigationItem::query()->create([
            'key' => 'test.'.strtolower(str()->random(8)),
            'navigation_menu_id' => $menu->getKey(),
            'link_type' => NavigationLinkType::SystemRoute,
            'route_name' => $routeName,
            'audience' => $audience,
            'is_active' => true,
            'sort_order' => $order,
        ]);
        $item->translations()->createMany([
            ['locale' => 'en', 'label' => $englishLabel],
            ['locale' => 'pl', 'label' => $polishLabel],
        ]);

        return $item;
    }
}
