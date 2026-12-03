<?php

declare(strict_types=1);

namespace App\Filament\Resources\PointPayments\Pages;

use App\Filament\Resources\PointPayments\PointPaymentResource;
use App\Filament\Widgets\PointPaymentsChart;
use Filament\Resources\Pages\ListRecords;

final class ListPointPayments extends ListRecords
{
    protected static string $resource = PointPaymentResource::class;

    protected function getHeaderWidgets(): array
    {
        return [PointPaymentsChart::class];
    }
}
