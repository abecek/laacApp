<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDatabase\RunAdminGameDatabaseDiagnostic;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\GameDatabase\Contracts\GameDatabaseConnectionProbeInterface;
use App\Domain\GameDatabase\Contracts\GameDatabaseTunnelProbeInterface;
use App\Domain\GameDatabase\GameDatabaseFailureCategory;
use App\Domain\GameDatabase\GameDatabaseProbeResult;
use App\Domain\GameDatabase\GameDatabaseTestStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameDatabaseDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cli_reports_that_ssh_is_not_used_by_a_direct_connection(): void
    {
        $this->artisan('game-db:ssh-test')
            ->expectsOutputToContain('SSH tunneling is not enabled')
            ->assertSuccessful();
    }

    public function test_cli_tests_the_game_database_with_a_sanitized_result(): void
    {
        $this->app->instance(
            GameDatabaseConnectionProbeInterface::class,
            new FixedGameDatabaseConnectionProbe(
                new GameDatabaseProbeResult(true, 12),
            ),
        );

        $this->artisan('game-db:connection-test')
            ->expectsOutputToContain('accepted the configured credentials')
            ->expectsOutputToContain('Duration: 12 ms')
            ->assertSuccessful();
    }

    public function test_super_admin_diagnostic_is_rate_limited_and_audited_without_connection_details(): void
    {
        config()->set('game-database.transport', 'ssh_tunnel');
        config()->set('game-database.ssh.host', 'private.example.com');
        config()->set('game-database.ssh.user', 'private-user');
        config()->set('game-database.ssh.private_key_file', '/private/key');
        config()->set('game-database.ssh.known_hosts_file', '/private/known_hosts');

        $this->app->instance(
            GameDatabaseTunnelProbeInterface::class,
            new FixedGameDatabaseTunnelProbe(new GameDatabaseProbeResult(true, 7)),
        );

        $adminUser = $this->superAdmin();
        $this->actingAs($adminUser, 'admin');
        $runner = $this->app->make(RunAdminGameDatabaseDiagnostic::class);

        $first = $runner->testSshTunnel($adminUser);
        $second = $runner->testSshTunnel($adminUser);

        $this->assertSame(GameDatabaseTestStatus::Successful, $first->status);
        $this->assertSame(GameDatabaseFailureCategory::RateLimited, $second->failureCategory);
        $this->assertDatabaseCount('admin_user_activity_events', 2);

        $events = $adminUser->activityEvents()->oldest()->get();
        $this->assertSame(AdminUserActivityType::GameDatabaseSshTunnelTested, $events[0]->activity_type);
        $this->assertSame('successful', $events[0]->context['result']);
        $this->assertSame('ssh_tunnel', $events[0]->context['transport']);
        $this->assertSame(7, $events[0]->context['duration_ms']);
        $this->assertArrayNotHasKey('host', $events[0]->context);
        $this->assertArrayNotHasKey('user', $events[0]->context);
        $this->assertArrayNotHasKey('private_key_file', $events[0]->context);
    }

    public function test_non_super_admin_cannot_run_diagnostics_through_the_application_service(): void
    {
        $adminUser = AdminUser::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->app->make(RunAdminGameDatabaseDiagnostic::class)
            ->testDatabaseConnection($adminUser);
    }

    private function superAdmin(): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();
        $adminUser->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );

        return $adminUser;
    }
}

final readonly class FixedGameDatabaseConnectionProbe implements GameDatabaseConnectionProbeInterface
{
    public function __construct(private GameDatabaseProbeResult $result) {}

    public function probe(string $connectionName): GameDatabaseProbeResult
    {
        return $this->result;
    }
}

final readonly class FixedGameDatabaseTunnelProbe implements GameDatabaseTunnelProbeInterface
{
    public function __construct(private GameDatabaseProbeResult $result) {}

    public function probe(string $host, int $port, int $timeoutSeconds): GameDatabaseProbeResult
    {
        return $this->result;
    }
}
