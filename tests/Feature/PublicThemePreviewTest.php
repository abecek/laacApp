<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Content\ContentType;
use App\Models\Content\ContentEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

final class PublicThemePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_routes_are_opt_in_and_keep_the_prefix_out_of_the_default_portal(): void
    {
        $this->withoutVite();
        config(['themes.public.active' => 'main', 'themes.public.preview_enabled' => false]);
        $this->get('/main/news')->assertNotFound();
        $this->get('/harbor/news')->assertNotFound();

        config(['themes.public.preview_enabled' => true]);
        $this->get('/news')->assertOk()->assertSee('data-public-theme="main"', false)
            ->assertDontSee('href="https://laac.test/main/news"', false);
        $this->get('/main/news')->assertOk()->assertSee('data-public-theme="main"', false)
            ->assertSee('href="https://laac.test/main/news"', false);
        $preview = $this->get('/harbor/news')->assertOk()->assertSee('data-public-theme="harbor"', false)
            ->assertSee('href="https://laac.test/harbor/news"', false)
            ->assertSee('rel="canonical" href="https://laac.test/news"', false)
            ->assertSee('name="robots" content="noindex, follow"', false)
            ->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->assertStringContainsString('no-store', (string) $preview->headers->get('Cache-Control'));
        $this->get('/news')->assertOk()->assertSee('data-public-theme="main"', false)
            ->assertDontSee('href="https://laac.test/harbor/news"', false);

        $this->get('/missing-theme/news')->assertNotFound();
        $this->get('/harbor/admin/dashboard')->assertNotFound();
        $this->get('/harbor/api/v1/downloads')->assertNotFound();
        $this->get('/harbor/downloads/files/example/version')->assertNotFound();
        $this->get('/harbor/gallery/sample/images/'.Str::uuid().'/thumbnail')->assertNotFound();
    }

    public function test_routes_registered_after_preview_aliases_take_precedence(): void
    {
        $this->withoutVite();
        config(['themes.public.preview_enabled' => true]);

        Route::get('/harbor', static fn (): string => 'Application homepage');
        Route::get('/harbor/news', static fn (): string => 'Application news');

        $this->get('/harbor')->assertOk()->assertSeeText('Application homepage');
        $this->get('/harbor/news')->assertOk()->assertSeeText('Application news');
        $this->get('/harbor/pl/news')->assertOk()->assertSee('data-public-theme="harbor"', false);
    }

    public function test_preview_discovers_a_new_theme_without_rebuilding_the_routes(): void
    {
        $this->withoutVite();
        config(['themes.public.preview_enabled' => true]);

        $theme = 'cobalt-'.Str::lower(Str::random(12));
        $directory = resource_path('views/themes/'.$theme);
        File::makeDirectory($directory);
        try {
            $this->get('/'.$theme.'/news')->assertOk()
                ->assertSee('data-public-theme="'.$theme.'"', false)
                ->assertSee('href="https://laac.test/'.$theme.'/news"', false);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_language_changes_and_login_redirects_keep_the_preview_theme(): void
    {
        $this->withoutVite();
        config(['themes.public.preview_enabled' => true]);
        $this->get('/harbor/en/news')->assertRedirect('/harbor/news');
        $this->get('/harbor/pl/news')->assertOk()
            ->assertSee('data-public-theme="harbor"', false)
            ->assertSee('action="https://laac.test/harbor/language/en"', false)
            ->assertSee('name="redirect_to" type="hidden" value="/harbor/news"', false)
            ->assertSee('rel="canonical" href="https://laac.test/pl/news"', false);
        $this->post('/harbor/language/br', ['redirect_to' => '/harbor/br/news?from=test'])
            ->assertStatus(303)->assertRedirect('/harbor/br/news?from=test');
        $this->post('/harbor/language/br', ['redirect_to' => '/main/br/news'])
            ->assertStatus(303)->assertRedirect('/harbor/br');

        $this->get('/harbor/account')->assertRedirect(route('theme-preview.login.show', [
            'previewTheme' => 'harbor',
            'redirect' => 'https://laac.test/harbor/account',
        ]));
    }

    public function test_livewire_uses_the_preview_theme_from_the_original_page_on_update(): void
    {
        $this->withoutVite();
        config([
            'themes.public.preview_enabled' => true,
            'content.public.news_per_page' => 1,
        ]);
        foreach (['older-preview-post', 'newer-preview-post'] as $index => $slug) {
            ContentEntry::query()->create([
                'type' => ContentType::News,
                'status' => ContentEntry::STATUS_PUBLISHED,
                'title' => $slug,
                'slug' => $slug,
                'excerpt' => $slug,
                'body' => $slug,
                'published_at' => now()->subMinutes(2 - $index),
            ]);
        }

        $html = $this->get('/harbor/news')->assertOk()->getContent();
        $this->assertIsString($html);
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $html, $matches));
        $updateUrl = route('default-livewire.update');
        $payload = [
            'components' => [[
                'snapshot' => html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5),
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'nextPage', 'params' => []]],
            ]],
        ];
        $headers = ['X-Livewire' => 'true'];
        $response = $this->postJson($updateUrl, $payload, $headers)->assertOk();

        $updated = $response->json('components.0.effects.html');
        $this->assertIsString($updated);
        $this->assertStringContainsString('https://laac.test/harbor/news/older-preview-post', $updated);

        Livewire::flushState();
        config(['themes.public.preview_enabled' => false]);
        $this->postJson($updateUrl, $payload, $headers)->assertNotFound();
    }
}
