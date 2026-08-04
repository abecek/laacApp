<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\GameDriver\GameDriverCapability;
use Laac\ExampleGameDriver\ExampleGameDriver;
use Tests\TestCase;

class GameDriverPackageDiscoveryTest extends TestCase
{
    public function test_example_package_depends_on_full_laac_project_and_is_discovered(): void
    {
        $manifest = json_decode(
            (string) file_get_contents(base_path('packages/laac/example-game-driver/composer.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->assertSame('dev-main', $manifest['require']['laac/account-maker']);
        $this->assertTrue($this->app->make(GameDriverRegistry::class)->has('example'));
    }

    public function test_discovered_package_resolves_through_public_registry_contract(): void
    {
        config()->set('game-driver.driver', 'example');
        config()->set('game-driver.profile', 'auto');

        $driver = $this->app->make(ResolveActiveGameDriver::class)->resolve();

        $this->assertInstanceOf(ExampleGameDriver::class, $driver);
        $this->assertSame('example-v1', $driver->descriptor()->profile);
        $this->assertSame('laac/example-game-driver', $driver->descriptor()->packageName);
        $this->assertTrue($driver->descriptor()->supports(GameDriverCapability::CharacterBulkRead));
        $this->assertTrue($driver->descriptor()->supports(GameDriverCapability::CharacterDeltaRead));
        $this->assertTrue($driver->descriptor()->supports(GameDriverCapability::OnlineSnapshotRead));
    }

    public function test_status_command_identifies_the_active_composer_package(): void
    {
        config()->set('game-driver.driver', 'example');

        $this->artisan('game:driver:status')
            ->expectsOutputToContain('laac/example-game-driver')
            ->assertSuccessful();
    }

    public function test_example_package_supports_safe_cli_schema_inspection(): void
    {
        config()->set('game-driver.driver', 'example');

        $this->artisan('game:driver:schema-check')
            ->expectsOutputToContain('compatible')
            ->expectsOutputToContain('example-v1')
            ->assertSuccessful();
    }
}
