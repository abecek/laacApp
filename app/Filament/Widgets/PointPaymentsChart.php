<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Application\ItemShop\Payments\PointPaymentGateways;
use App\Application\ItemShop\Payments\ReadPointPaymentStatistics;
use App\Filament\Resources\PointPayments\PointPaymentResource;
use Filament\Widgets\ChartWidget;

final class PointPaymentsChart extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '240px';

    public ?string $filter = null;

    /** @SuppressWarnings("PHPMD.StaticAccess") The widget shares the resource's permissions. */
    public static function canView(): bool
    {
        return PointPaymentResource::canViewAny();
    }

    public function getHeading(): string
    {
        return 'Purchased points';
    }

    /** @return array<string, string> */
    protected function getFilters(): array
    {
        return [
            'live:7' => 'Live · 7 days',
            'live:30' => 'Live · 30 days',
            'live:90' => 'Live · 90 days',
            'sandbox:7' => 'Sandbox · 7 days',
            'sandbox:30' => 'Sandbox · 30 days',
            'sandbox:90' => 'Sandbox · 90 days',
        ];
    }

    /** Return one dataset for the selected environment and range. */
    protected function getData(): array
    {
        abort_unless(self::canView(), 403);
        $mode = app(PointPaymentGateways::class)->getReportingMode();
        $filter = $this->filter !== null && isset($this->getFilters()[$this->filter]) ? $this->filter : "$mode:30";
        [$mode, $days] = explode(':', $filter);
        $stats = app(ReadPointPaymentStatistics::class)->getDailyCredits($mode, (int) $days);

        return [
            'labels' => $stats['labels'],
            'datasets' => [[
                'label' => 'Points credited · '.number_format($stats['payments']).' paid top-ups',
                'data' => $stats['points'],
            ]],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
