<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Content\ContentType;
use App\Infrastructure\Release\LaacVersion;
use App\Models\Content\ContentEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_route_renders_the_public_news_section_without_placeholders(): void
    {
        $this->withoutVite();
        config(['themes.public.brand_name' => null, 'app.name' => 'LAAC Account Maker']);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('LAAC Account Maker');
        $response->assertSee('Latest News');
        $response->assertDontSee('Public portal content area');
        $response->assertDontSee('Changelog placeholder');
        $response->assertDontSee('Public theme foundation');
        $response->assertDontSee('Future news posts will stack vertically');
    }

    public function test_both_themes_show_the_laac_version_in_the_footer(): void
    {
        $this->withoutVite();
        $version = app(LaacVersion::class)->current();

        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->get('/')->assertOk()
                ->assertSee('<p class="laac-footer-version">'.$version.'</p>', false);
        }
    }

    public function test_home_route_renders_published_news_from_public_content_service(): void
    {
        $this->withoutVite();

        ContentEntry::query()->create([
            'type' => ContentType::News,
            'status' => ContentEntry::STATUS_PUBLISHED,
            'title' => 'Server opening announcement',
            'slug' => 'server-opening-announcement',
            'excerpt' => 'The server opens this weekend.',
            'published_at' => now()->subMinute(),
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Server opening announcement');
        $response->assertSee(route('news.show', 'server-opening-announcement'), false);
        $response->assertSee('The server opens this weekend.');
    }
}
