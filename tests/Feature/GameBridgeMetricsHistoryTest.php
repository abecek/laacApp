<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\CollectGameBridgeMetrics;
use App\Application\GameBridge\GameBridgeMetricSample;
use App\Application\GameBridge\ReadGameBridgeMetrics;
use App\Application\GameBridge\ReadGameBridgeMetricsHistory;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\AdminRoleKey;
use App\Filament\Pages\GameBridgeMetricsHistory;
use App\Filament\Widgets\GameBridgeMetricsChart;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GameBridgeMetricsHistoryTest extends TestCase
{
    use RefreshDatabase;

    private FakeGameBridgeTransport $bridge;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set([
            'game-bridge.enabled' => true, 'game-bridge-metrics.enabled' => true,
            'game-bridge-metrics.schedule' => '* * * * *',
            'game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
        ]);
        $driver = new FakeGuildDriver;
        $driver->bridge = $this->bridge = new FakeGameBridgeTransport;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);
        $this->bridge->metricsData = $this->sample();
    }

    public function test_collection_deduplicates_and_handles_restart_without_sending_commands(): void
    {
        $collector = app(CollectGameBridgeMetrics::class);
        $this->assertSame('collected', $collector->run());
        $this->assertSame('unchanged', $collector->run());
        $this->bridge->metricsData['instance_start_ms'] = 200;
        $this->assertSame('collected', $collector->run());
        $this->assertDatabaseCount('game_bridge_metric_samples', 2);
        $this->assertSame(0, $this->bridge->sends);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_stale_future_missing_and_malformed_reports_do_not_create_healthy_zero_samples(): void
    {
        $collector = app(CollectGameBridgeMetrics::class);
        foreach ([null, ['checked_at' => time()], $this->sample(['checked_at' => time() - 1000]),
            $this->sample(['checked_at' => time() + 60]), $this->sample(['pending' => -1]),
            $this->sample(['ticks' => 'invalid'])] as $data) {
            $this->bridge->metricsData = $data;
            $this->assertContains($collector->run(), ['unavailable', 'stale']);
        }
        $this->assertDatabaseCount('game_bridge_metric_samples', 0);
        config()->set('game-bridge-metrics.enabled', false);
        $this->assertSame('disabled', $collector->run());
    }

    public function test_five_minute_reports_use_the_advertised_interval_for_freshness(): void
    {
        $this->bridge->metricsData = $this->sample([
            'checked_at' => time() - 240, 'report_interval_seconds' => 300,
        ]);
        $this->assertSame('collected', app(CollectGameBridgeMetrics::class)->run());
        $this->assertStringNotContainsString('stale', app(ReadGameBridgeMetrics::class)->read());
        $this->assertSame('Current', app(ReadGameBridgeMetricsHistory::class)->status()['state']);
    }

    public function test_outage_does_not_replace_history_and_disabled_collection_never_reads_the_source(): void
    {
        $collector = app(CollectGameBridgeMetrics::class);
        $collector->run();
        $this->bridge->metricsUnavailable = true;
        $this->artisan('game:bridge:collect-metrics')->expectsOutput('Bridge metrics: unavailable.')->assertFailed();
        $this->assertDatabaseCount('game_bridge_metric_samples', 1);
        $this->assertSame('unavailable', app(ReadGameBridgeMetricsHistory::class)->status()['collector']);
        $reads = $this->bridge->metricsReads;
        config()->set('game-bridge.enabled', false);
        $this->assertSame('disabled', $collector->run());
        $this->assertSame($reads, $this->bridge->metricsReads);
    }

    public function test_chart_preserves_peaks_weights_averages_and_keeps_missing_buckets_null(): void
    {
        $this->travelTo(now()->startOfHour()->addMinutes(30));
        $collector = app(CollectGameBridgeMetrics::class);
        $this->bridge->metricsData = $this->sample([
            'checked_at' => now()->subMinute()->timestamp, 'ticks' => 1, 'tick_ms' => 100,
            'tick_avg_ms' => 100, 'tick_max_ms' => 100,
        ]);
        $collector->run();
        $this->bridge->metricsData = $this->sample([
            'checked_at' => now()->subMinute()->addSecond()->timestamp, 'ticks' => 9, 'tick_ms' => 90,
            'tick_avg_ms' => 10, 'tick_max_ms' => 20,
        ]);
        $collector->run();
        $chart = app(ReadGameBridgeMetricsHistory::class)->chart('1h', 'duration');
        $this->assertContains(19.0, $chart['datasets'][0]['data']);
        $this->assertContains(100.0, $chart['datasets'][1]['data']);
        $this->assertContains(null, $chart['datasets'][0]['data']);
        $this->assertLessThanOrEqual(242, count($chart['labels']));
        $work = app(ReadGameBridgeMetricsHistory::class)->chart('1h', 'work');
        $this->assertSame(3.0, max($work['datasets'][1]['data']));
    }

    public function test_scope_isolation_and_retention_never_read_or_modify_the_game_queue(): void
    {
        app(CollectGameBridgeMetrics::class)->run();
        config()->set('game-driver.profile', 'another-profile');
        $this->assertSame('No samples', app(ReadGameBridgeMetricsHistory::class)->status()['state']);
        DB::table('game_bridge_metric_samples')->update(['collected_at' => now()->subDays(8)]);
        config()->set('game-driver.profile', 'test');
        $this->bridge->metricsData['instance_start_ms'] = 999;
        app(CollectGameBridgeMetrics::class)->run();
        $this->artisan('game:bridge:prune-metrics')->assertSuccessful();
        $this->assertDatabaseCount('game_bridge_metric_samples', 1);
        $this->assertSame(0, $this->bridge->sends);
    }

    public function test_admin_history_and_widgets_are_authorized_and_render_without_a_game_connection(): void
    {
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        config()->set(['game-driver.driver' => 'null', 'database.connections.game.driver' => 'invalid']);
        $page = Livewire::test(GameBridgeMetricsHistory::class);
        $page->assertSuccessful()->assertSee('No samples');
        $system = collect(Filament::getNavigation())->first(fn ($group) => $group->getLabel() === 'System');
        $this->assertNotNull($system);
        $labels = collect($system->getItems())->map(fn ($item) => $item->getLabel())->values()->all();
        $metricsPosition = array_search('Game Bridge Metrics', $labels, true);
        $this->assertNotFalse($metricsPosition);
        $this->assertSame('Game Bridge Operations', $labels[$metricsPosition + 1]);
        $page->set('range', '7d')->assertSuccessful();
        Livewire::test(GameBridgeMetricsChart::class)->assertSuccessful();
        $this->assertSame(0, $this->bridge->metricsReads);
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $this->assertFalse(GameBridgeMetricsHistory::canAccess());
        Livewire::test(GameBridgeMetricsChart::class)->assertForbidden();
    }

    public function test_every_chart_heading_has_its_own_accessible_explanation(): void
    {
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $expected = [
            'queue' => 'Sustained growth',
            'age' => 'This is not the average waiting time',
            'duration' => 'a low average can hide spikes',
            'work' => 'outcome counters use rolling 60-second windows',
        ];
        foreach ($expected as $kind => $explanation) {
            $widget = new GameBridgeMetricsChart;
            $widget->kind = $kind;
            $html = Livewire::test(GameBridgeMetricsChart::class, ['kind' => $kind])->html();
            $this->assertStringNotContainsString('<', $widget->getHeading());
            $this->assertStringNotContainsString('&lt;span', $html);
            $this->assertStringNotContainsString('&lt;button', $html);
            $this->assertMatchesRegularExpression(
                '/<h2[^>]*>\s*'.preg_quote($widget->getHeading(), '/').'\s*<\/h2>/', $html,
            );
            $this->assertStringContainsString('fi-section-header-after-ctn', $html);
            $this->assertStringContainsString('<canvas', $html);
            $this->assertStringContainsString('style="height: 280px"', $html);
            $this->assertStringContainsString('maintainAspectRatio', $html);
            $this->assertStringContainsString('responsive', $html);
            $this->assertStringContainsString('maxTicksLimit', $html);
            $this->assertStringContainsString('beginAtZero', $html);
            $this->assertStringContainsString($explanation, $widget->getChartHelp());
            $this->assertStringContainsString('aria-label="About:', $html);
            $this->assertStringContainsString('x-tooltip=', $html);
            $this->assertStringContainsString('x-on:click=', $html);
            $this->assertStringContainsString('x-on:keydown.escape=', $html);
            $this->assertStringContainsString('type="button"', $html);
            $this->assertStringContainsString('<svg', $html);
        }
    }

    /** @return array<string, mixed> */
    private function sample(array $overrides = []): array
    {
        return array_replace(array_fill_keys(GameBridgeMetricSample::FIELDS, 0), [
            'checked_at' => time(), 'instance_start_ms' => 100, 'report_interval_seconds' => 60,
            'handlers' => [], 'applied_last_60s' => 3,
        ], $overrides);
    }
}
