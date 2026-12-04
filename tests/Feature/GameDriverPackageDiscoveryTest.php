<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use Tests\TestCase;

class GameDriverPackageDiscoveryTest extends TestCase
{
    public function test_tfs_package_depends_on_full_laac_project_and_is_discovered(): void
    {
        $manifest = json_decode(
            (string) file_get_contents(base_path('packages/laac/tfs-game-driver/composer.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->assertSame('dev-main', $manifest['require']['laac/account-maker']);
        $this->assertTrue($this->app->make(GameDriverRegistry::class)->has('tfs'));
    }

    public function test_status_command_identifies_the_active_composer_package(): void
    {
        config()->set('game-driver.driver', 'tfs');
        config()->set('game-driver.profile', 'nekiro-1.5-8.6');

        $this->artisan('game:driver:status')
            ->expectsOutputToContain('laac/tfs-game-driver')
            ->assertSuccessful();
    }
}
