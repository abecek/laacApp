<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Application\GameBridge\ReadGameBridgeMetricsHistory;
use App\Filament\Pages\GameBridgeMetricsHistory;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class GameBridgeMetricsChart extends ChartWidget
{
    protected static bool $isDiscovered = false;

    #[Locked]
    public string $kind = 'queue';

    #[Locked]
    public string $range = '1h';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '280px';

    protected string $view = 'filament.widgets.game-bridge-metrics-chart';

    /**
     * Do not expose metrics via a directly mounted widget without the page permission.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Shared permission gate belongs to the owning page.
     */
    public static function canView(): bool
    {
        return GameBridgeMetricsHistory::canAccess();
    }

    /** Keep the section title plain text; help is rendered in the separate header-action slot. */
    public function getHeading(): string
    {
        return match ($this->kind) {
            'age' => 'Oldest queued command (seconds)',
            'duration' => 'Bridge processing time (ms)',
            'work' => 'Processing and budget protection',
            default => 'Pending commands by category',
        };

    }

    /** Explain the chart's scope and warning signs without implying that telemetry proves server health. */
    public function getChartHelp(): string
    {
        return match ($this->kind) {
            'age' => 'Shows how long the oldest queued command has been waiting, in seconds. '
                .'A rising value can mean a stuck command, retries or an outage, even with a small queue. '
                .'Above 60 seconds, inspect the operation journal. This is not the average waiting time.',
            'duration' => 'Shows average and maximum bridge-pass and command-attempt durations in milliseconds, '
                .'including database waits. High maxima can indicate game pauses; a low average can hide spikes. '
                .'Investigate handler maxima above 20 ms or pass maxima above 50 ms. '
                .'These are investigation thresholds, not proof of overload or measurements of total TFS load.',
            'work' => 'Shows command attempts, applied/rejected outcomes and passes that hit a work-budget limit. '
                .'Many attempts with few completions can indicate retries. Rejections can be legitimate refusals. '
                .'Repeated budget limits together with a growing queue suggest insufficient processing capacity. '
                .'Values show bucket peaks, not totals; outcome counters use rolling 60-second windows.',
            default => 'Shows pending security commands (bans/kicks), other business commands and guild activity '
                .'notifications. A brief rise followed by a fall is normal after a burst. Sustained growth, '
                .'especially with increasing waiting time, suggests a backlog or repeated failures. '
                .'Check pending security actions promptly. Values show bucket peaks; gaps are missing data, not zero.',
        };
    }

    /**
     * Charts are local-only and use the same authorization on every data request.
     *
     * @return array<string, mixed>
     *
     * @throws QueryException If local history cannot be read.
     * @throws InvalidArgumentException If collection cron configuration is invalid.
     * @throws RuntimeException If no next collection time can be calculated.
     * @throws HttpException If the administrator lacks the status-view permission.
     */
    protected function getData(): array
    {
        abort_unless(self::canView(), 403);

        return app(ReadGameBridgeMetricsHistory::class)->chart($this->range, $this->kind);
    }

    protected function getType(): string
    {
        return 'line';
    }

    /** Fill the explicitly sized chart container rather than deriving height from the canvas aspect ratio. */
    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => false,
            'scales' => [
                'x' => ['ticks' => ['autoSkip' => true, 'maxTicksLimit' => 8, 'maxRotation' => 0]],
                'y' => ['beginAtZero' => true, 'min' => 0],
            ],
        ];
    }
}
