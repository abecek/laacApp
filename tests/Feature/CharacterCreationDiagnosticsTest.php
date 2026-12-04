<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Creation\ReadCharacterCreationConfiguration;
use App\Domain\Auth\AdminRoleKey;
use App\Filament\Pages\SystemStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CharacterCreationDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'tfs', 'game-driver.profile' => 'nekiro-1.5-8.6',
            'game-character-creation.enabled' => false,
            'tfs-character-creation.mode' => 'json', 'tfs-character-creation.json_path' => base_path(
                'packages/laac/tfs-game-driver/resources/character-templates.example.json'),
            'game-account.runtime_connection_name' => 'not-configured-private-password']);
    }

    public function test_disabled_creation_can_have_valid_local_configuration_without_connecting_to_tfs(): void
    {
        $result = app(ReadCharacterCreationConfiguration::class)->read();
        $this->assertFalse($result['enabled']);
        $this->assertFalse($result['databaseChecked']);
        $this->assertSame([], $result['issues']);
        $this->assertSame('json', $result['mode']);
        $this->assertSame(1, $result['templates']);
        config()->set('game-character-creation.enabled', true);
        $this->assertTrue(app(ReadCharacterCreationConfiguration::class)->read()['enabled']);
    }

    public function test_core_limits_and_unsupported_drivers_are_reported_as_configuration_issues(): void
    {
        config()->set(['game-character-creation.maximum_per_account' => 0,
            'game-character-creation.requests_per_minute' => 'wrong', 'game-driver.driver' => 'null']);
        $this->assertCount(3, app(ReadCharacterCreationConfiguration::class)->read()['issues']);
    }

    public function test_invalid_forbidden_fragment_configuration_is_reported_in_system_status(): void
    {
        config()->set('game-character-creation.name_forbidden_fragments', ['go.*d']);
        $result = app(ReadCharacterCreationConfiguration::class)->read();
        $this->assertStringContainsString('name_forbidden_fragments', implode(' ', $result['issues']));
    }

    public function test_remote_failure_is_sanitized_and_the_probe_is_rate_limited(): void
    {
        $actor = $this->superAdmin();
        $reader = app(ReadCharacterCreationConfiguration::class);
        $result = $reader->testDatabase($actor);
        $this->assertNotEmpty($result['issues']);
        $this->assertFalse($result['databaseChecked']);
        $this->assertStringNotContainsString('private-password', implode(' ', $result['issues']));
        $this->assertStringContainsString('wait ten seconds', implode(' ', $reader->testDatabase($actor)['issues']));
    }

    public function test_regular_admin_cannot_probe_tfs_even_by_calling_the_application_service_directly(): void
    {
        $this->expectException(AuthorizationException::class);
        app(ReadCharacterCreationConfiguration::class)->testDatabase(AdminUser::factory()->create());
    }

    public function test_system_status_renders_local_results_and_remote_action_failure_without_raw_exceptions(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');
        Livewire::test(SystemStatus::class)
            ->assertSee('Character creation: disabled')
            ->assertSee('Configuration: checks passed')
            ->assertSee('Template source: json; starters: 1.')
            ->assertSee('TFS not tested.')
            ->callAction(TestAction::make('validateCharacterCreation')->schemaComponent('characterCreation', 'content'))
            ->assertSee('Configuration: requires attention')
            ->assertSee('TFS validation failed.')
            ->assertDontSee('private-password');
    }

    public function test_system_status_shows_actionable_missing_template_configuration(): void
    {
        config()->set('tfs-character-creation.json_path', '/nonexistent/starter.json');
        $this->actingAs($this->superAdmin(), 'admin')->get('/admin/system-status')
            ->assertOk()->assertSee('Configuration: requires attention')->assertSee('No starter templates');
    }

    private function superAdmin(): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);
        $actor = AdminUser::factory()->create();
        $actor->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));

        return $actor;
    }
}
