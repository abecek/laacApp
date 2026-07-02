<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Content\PublicPostType;
use App\Models\Content\ContentPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_route_renders_the_public_theme_foundation(): void
    {
        $this->withoutVite();

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('LAAC Account Maker');
        $response->assertSee('Public portal content area');
    }

    public function test_home_route_renders_published_news_from_public_content_service(): void
    {
        $this->withoutVite();

        ContentPost::query()->create([
            'type' => PublicPostType::News,
            'status' => ContentPost::STATUS_PUBLISHED,
            'title' => 'Server opening announcement',
            'slug' => 'server-opening-announcement',
            'excerpt' => 'The public content service can now feed the homepage placeholder.',
            'published_at' => now()->subMinute(),
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Server opening announcement');
        $response->assertSee(route('news.show', 'server-opening-announcement'), false);
        $response->assertSee('The public content service can now feed the homepage placeholder.');
    }
}
