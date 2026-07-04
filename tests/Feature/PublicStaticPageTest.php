<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicStaticPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_rules_page_renders_public_placeholder(): void
    {
        $this->withoutVite();

        $this->get(route('server.rules'))
            ->assertOk()
            ->assertSee('Server Rules')
            ->assertSee('Future Consent Flow')
            ->assertSee('No database-backed rules');
    }

    public function test_support_page_renders_public_placeholder(): void
    {
        $this->withoutVite();

        $this->get(route('support.index'))
            ->assertOk()
            ->assertSee('Support')
            ->assertSee('Future Security Ticket Flow')
            ->assertSee('No ticket form');
    }

    public function test_public_navigation_links_to_server_rules_and_support(): void
    {
        $this->withoutVite();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('support.index'), false)
            ->assertSee(route('server.rules'), false);

        $this->get(route('register.show'))
            ->assertOk()
            ->assertSee(route('server.rules'), false);
    }
}
