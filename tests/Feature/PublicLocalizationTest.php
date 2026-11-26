<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Content\ContentType;
use App\Http\Middleware\SetPublicLocale;
use App\Models\Content\ContentEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class PublicLocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_html_not_found_page_links_to_the_homepage(): void
    {
        $this->get('/missing-public-page')
            ->assertNotFound()
            ->assertSee('404 · Page not found')
            ->assertSee('href="https://laac.test"', false)
            ->assertSee('Go to the homepage');

        $this->get('/pl/pages/missing-public-page')
            ->assertNotFound()
            ->assertSee('404 · Nie znaleziono strony')
            ->assertSee('href="https://laac.test/pl"', false)
            ->assertSee('Przejdź na stronę główną');
    }

    public function test_default_locale_uses_unprefixed_public_urls(): void
    {
        $this->withoutVite();

        $this->get('/news')
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('href="https://laac.test/news"', false)
            ->assertSee('rel="canonical" href="https://laac.test/news"', false)
            ->assertSee('hreflang="pl" href="https://laac.test/pl/news"', false)
            ->assertSee('hreflang="pt-BR" href="https://laac.test/br/news"', false)
            ->assertSee('hreflang="x-default" href="https://laac.test/news"', false);
    }

    public function test_non_default_url_sets_locale_cookie_and_localizes_shared_navigation(): void
    {
        $this->withoutVite();

        $this->get('/pl/news')
            ->assertOk()
            ->assertCookie('laac_locale', 'pl')
            ->assertSee('<html lang="pl">', false)
            ->assertSee('Aktualności')
            ->assertSee('href="https://laac.test/pl/changelog"', false)
            ->assertSee('action="https://laac.test/language/en"', false)
            ->assertSee('value="/news"', false);
    }

    public function test_brazilian_url_uses_project_url_key_and_standard_html_language(): void
    {
        $this->withoutVite();

        $this->get('/br/server-rules')
            ->assertOk()
            ->assertCookie('laac_locale', 'br')
            ->assertSee('<html lang="pt-BR">', false)
            ->assertSee('Regras do servidor')
            ->assertSee('href="https://laac.test/br/news"', false);
    }

    public function test_localized_detail_route_preserves_controller_parameters_and_localized_links(): void
    {
        $this->withoutVite();

        ContentEntry::query()->create([
            'type' => ContentType::News,
            'status' => ContentEntry::STATUS_PUBLISHED,
            'title' => 'Localized route binding',
            'slug' => 'localized-route-binding',
            'excerpt' => 'Localized route binding excerpt.',
            'body' => 'Localized route binding body.',
            'published_at' => now()->subHour(),
        ]);

        $this->get('/pl/news/localized-route-binding')
            ->assertOk()
            ->assertSee('Localized route binding')
            ->assertSee('href="https://laac.test/pl/news"', false)
            ->assertSee('rel="canonical" href="https://laac.test/news/localized-route-binding"', false)
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertDontSee('hreflang="pl"', false);
    }

    public function test_default_locale_prefix_redirects_to_canonical_url_and_preserves_page_query(): void
    {
        $this->get('/en/news?page=2')
            ->assertMovedPermanently()
            ->assertRedirect('https://laac.test/news?page=2')
            ->assertCookie('laac_locale', 'en');
    }

    public function test_locale_cookie_redirects_only_indexable_unprefixed_get_routes(): void
    {
        $this->withoutVite();

        $this->withCookie('laac_locale', 'br')
            ->get('/news?page=2')
            ->assertFound()
            ->assertRedirect('https://laac.test/br/news?page=2');

        $this->withCookie('laac_locale', 'br')
            ->get('/login')
            ->assertOk()
            ->assertSee('<html lang="en">', false);

        $this->withCookie('laac_locale', 'br')
            ->get('/br/login')
            ->assertOk()
            ->assertSee('<html lang="pt-BR">', false);
    }

    public function test_locale_switch_persists_choice_and_rejects_unsafe_or_mismatched_targets(): void
    {
        $this->post('/language/en', ['redirect_to' => '/news'])
            ->assertStatus(303)
            ->assertRedirect('/news')
            ->assertCookie('laac_locale', 'en');

        $this->post('/language/pl', ['redirect_to' => 'https://attacker.example/news'])
            ->assertStatus(303)
            ->assertRedirect('/pl')
            ->assertCookie('laac_locale', 'pl');

        $this->post('/language/pl', ['redirect_to' => '/news'])
            ->assertStatus(303)
            ->assertRedirect('/pl');
    }

    public function test_sensitive_and_account_routes_are_available_with_explicit_locale_prefixes(): void
    {
        $this->withoutVite();

        $this->get('/pl/login')
            ->assertOk()
            ->assertSee('action="https://laac.test/language/en"', false);

        $this->get('/br/account')
            ->assertRedirectContains('/br/login');
    }

    public function test_account_dashboard_copy_and_links_are_localized(): void
    {
        $this->withoutVite();

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'status' => PublicUserStatus::Active,
            'recovery_key_hash' => null,
        ]);

        $this->actingAs($user);

        $this->get('/pl/account')
            ->assertOk()
            ->assertSee('Moje konto')
            ->assertSee('Klucz odzyskiwania')
            ->assertSee('Niewygenerowany')
            ->assertSee('Aktywne')
            ->assertSee('href="https://laac.test/pl/account/profile"', false)
            ->assertDontSee('Public account overview');

        $this->get('/br/account')
            ->assertOk()
            ->assertSee('Minha conta')
            ->assertSee('Chave de recuperação')
            ->assertSee('Não gerada')
            ->assertSee('Ativa')
            ->assertSee('href="https://laac.test/br/account/profile"', false)
            ->assertDontSee('Public account overview');
    }

    public function test_admin_routes_remain_unprefixed_and_ignore_public_locale_cookie(): void
    {
        $this->withCookie('laac_locale', 'br')
            ->get('/admin/login')
            ->assertOk()
            ->assertCookieMissing('laac_locale');

        $this->get('/pl/admin/login')->assertNotFound();
        $this->get('/br/admin/login')->assertNotFound();
    }

    public function test_unknown_locale_prefix_is_not_accepted(): void
    {
        $this->get('/de/news')->assertNotFound();
    }

    public function test_public_locale_middleware_is_persisted_for_livewire_updates(): void
    {
        $this->assertContains(SetPublicLocale::class, Livewire::getPersistentMiddleware());
    }

    public function test_livewire_navigation_page_loads_still_receive_localized_view_data(): void
    {
        $this->withoutVite();

        // Livewire sends `X-Livewire` for whole-document fetches too, such as `wire:navigate` and redirects it
        // follows. Those render the public layout, so skipping the localized view data breaks the shared topbar.
        $this->withHeaders(['X-Livewire' => '1'])
            ->get(route('login.show'))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_non_indexable_routes_do_not_render_canonical_or_language_alternates(): void
    {
        $this->withoutVite();

        $this->get('/pl/login')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertDontSee('hreflang=', false);
    }

    public function test_dynamic_public_route_groups_are_fail_closed_for_search_indexing(): void
    {
        $this->withoutVite();

        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->get('/register')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->get('/support')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->get('/account')
            ->assertRedirect()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->get('/news')
            ->assertOk()
            ->assertHeaderMissing('X-Robots-Tag')
            ->assertDontSee('<meta name="robots" content="noindex', false);
    }

    public function test_configured_default_locale_controls_prefix_canonicalization(): void
    {
        config()->set('public-localization.default', 'pl');

        $this->withoutVite();

        $this->get('/news')
            ->assertOk()
            ->assertSee('<html lang="pl">', false);

        $this->get('/pl/news')
            ->assertMovedPermanently()
            ->assertRedirect('https://laac.test/news');

        $this->get('/en/news')
            ->assertOk()
            ->assertSee('<html lang="en">', false);
    }

    public function test_default_and_fallback_locales_must_be_enabled(): void
    {
        config()->set('public-localization.default', 'de');

        $this->expectException(InvalidArgumentException::class);

        new PublicLocaleRegistry(config());
    }
}
