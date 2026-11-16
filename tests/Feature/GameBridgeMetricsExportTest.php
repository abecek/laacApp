<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ExportGameBridgeMetrics;
use App\Application\GameBridge\GameBridgeMetricSample;
use App\Application\GameBridge\GameBridgeMetricsHistoryConfiguration;
use App\Domain\Auth\AdminRoleKey;
use App\Filament\Pages\GameBridgeMetricsHistory;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class GameBridgeMetricsExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        config()->set(['game-driver.driver' => 'export-test', 'game-driver.profile' => 'test',
            'game-bridge.enabled' => false, 'database.connections.game.driver' => 'invalid']);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
    }

    public function test_json_exports_unaggregated_samples_in_the_selected_utc_window_and_scope(): void
    {
        $this->sample(now()->timestamp - 3601);
        $this->sample(now()->timestamp - 3600, 7);
        $this->sample(now()->timestamp, 9);
        $this->sample(now()->timestamp + 1);
        $this->sample(now()->timestamp - 10, 99, ['scope_hash' => str_repeat('a', 64)]);

        $response = app(ExportGameBridgeMetrics::class)->download('1h', 'json');
        $json = json_decode($this->contents($response), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(2, $json['sample_count']);
        $this->assertSame([7, 9], array_column(array_column($json['samples'], 'metrics'), 'pending'));
        $this->assertSame('UTC', $json['metadata']['timezone']);
        $this->assertSame('none', $json['metadata']['aggregation']);
        $this->assertSame(gmdate('Y-m-d\TH:i:s\Z', now()->timestamp - 3600), $json['metadata']['from']);
        $this->assertSame(['attempts' => 2, 'total_ms' => 12, 'max_ms' => 8],
            $json['samples'][0]['metrics']['handlers']['bridge.ping.v1']);
        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_csv_has_stable_columns_numeric_values_handler_details_and_formula_protection(): void
    {
        $this->sample(now()->timestamp - 1, 5, ['server_key' => '=1+1']);
        $this->sample(now()->timestamp, 5, ['server_key' => ' =1+1']);
        $response = app(ExportGameBridgeMetrics::class)->download('6h', 'csv');
        $lines = explode("\r\n", trim($this->contents($response)));
        $header = str_getcsv($lines[0], ',', '"', '');
        $row = array_combine($header, str_getcsv($lines[1], ',', '"', ''));
        $this->assertSame("'=1+1", $row['server_key']);
        $second = array_combine($header, str_getcsv($lines[2], ',', '"', ''));
        $this->assertSame("' =1+1", $second['server_key']);
        $this->assertSame('5', $row['pending']);
        $this->assertSame('60', $row['report_interval_seconds']);
        $this->assertSame('100', $row['instance_start_ms']);
        $this->assertStringEndsWith('Z', $row['checked_at_utc']);
        $this->assertSame(2, json_decode($row['handlers_json'], true)['bridge.ping.v1']['attempts']);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
    }

    public function test_empty_exports_are_valid_and_livewire_download_uses_the_selected_period(): void
    {
        $exporter = app(ExportGameBridgeMetrics::class);
        $json = json_decode($this->contents($exporter->download('7d', 'json')), true);
        $this->assertSame([], $json['samples']);
        $this->assertSame(0, $json['sample_count']);
        $csv = trim($this->contents($exporter->download('7d', 'csv')));
        $this->assertStringContainsString('handlers_json', $csv);
        $this->assertStringNotContainsString("\n", $csv);

        $page = Livewire::test(GameBridgeMetricsHistory::class)->set('range', '6h');
        $page->assertSeeInOrder(['Refresh', 'Export JSON', 'Export CSV']);
        $page->call('export', 'json')->assertFileDownloaded(
            'game-bridge-metrics-6h-'.gmdate('Ymd-His', now()->timestamp).'.json',
        );
        $page->call('export', 'csv')->assertFileDownloaded(
            'game-bridge-metrics-6h-'.gmdate('Ymd-His', now()->timestamp).'.csv',
        );
    }

    public function test_export_rechecks_permissions_and_denies_direct_service_calls(): void
    {
        $page = Livewire::test(GameBridgeMetricsHistory::class);
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $page->call('export', 'json')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(ExportGameBridgeMetrics::class)->download('1h', 'csv');
    }

    #[DataProvider('invalidRequests')]
    public function test_export_rejects_forged_formats_and_ranges(string $range, string $format): void
    {
        $this->expectException(ValidationException::class);
        app(ExportGameBridgeMetrics::class)->download($range, $format);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidRequests(): iterable
    {
        yield 'unbounded range' => ['all', 'json'];
        yield 'unsupported format' => ['1h', '../../private'];
    }

    /** Consume the same deferred response body that Livewire captures for its download effect. */
    private function contents(StreamedResponse $response): string
    {
        return TestResponse::fromBaseResponse($response)->streamedContent();
    }

    /**
     * Insert historical local reports without resolving a TFS driver or querying its database.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function sample(int $checkedAt, int $pending = 0, array $overrides = []): void
    {
        $metrics = [...array_fill_keys(GameBridgeMetricSample::FIELDS, 0),
            'checked_at' => $checkedAt, 'instance_start_ms' => 100, 'report_interval_seconds' => 60,
            'pending' => $pending,
            'handlers' => ['bridge.ping.v1' => ['attempts' => 2, 'total_ms' => 12, 'max_ms' => 8]],
        ];
        DB::connection('app')->table('game_bridge_metric_samples')->insert([
            'scope_hash' => app(GameBridgeMetricsHistoryConfiguration::class)->scope(),
            'server_key' => 'primary', 'driver_key' => 'export-test', 'driver_profile' => 'test',
            'checked_at' => $checkedAt, 'instance_start_ms' => 100, 'collected_at' => now('UTC'),
            'metrics' => json_encode($metrics, JSON_THROW_ON_ERROR), ...$overrides,
        ]);
    }
}
