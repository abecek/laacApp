<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_home_route_renders_the_public_theme_foundation(): void
    {
        $this->withoutVite();

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('LAAC Account Maker');
        $response->assertSee('Public portal content area');
    }
}
