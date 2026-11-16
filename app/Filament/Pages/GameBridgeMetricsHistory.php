<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBridge\ExportGameBridgeMetrics;
use App\Application\GameBridge\ReadGameBridgeMetricsHistory;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use JsonException;
use Livewire\Attributes\Computed;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UnexpectedValueException;
use UnitEnum;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Exception imports document deferred export failures. */
final class GameBridgeMetricsHistory extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Game Bridge Metrics';

    protected static ?int $navigationSort = 59;

    protected string $view = 'filament.pages.game-bridge-metrics-history';

    protected ?string $heading = 'Game bridge metrics history';

    public string $range = '1h';

    /** Reuse the technical status permission for local-only operational history. */
    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SystemStatusView);
    }

    /**
     * Delegate authorized downloads; data access and serialization remain in the application exporter.
     *
     * @throws AuthorizationException If status-view permission was revoked.
     * @throws ValidationException If a forged request supplies an unsupported period or format.
     * @throws QueryException If streaming the local export fails.
     * @throws JsonException If stored/exported report JSON is invalid.
     * @throws GameBridgeException If a streamed numeric report fails validation.
     * @throws UnexpectedValueException If a streamed stored report is not an array.
     * @throws RuntimeException If writing the CSV stream fails.
     */
    public function export(string $format): StreamedResponse
    {
        return app(ExportGameBridgeMetrics::class)->download($this->range, $format);
    }

    /**
     * Authorize Livewire refreshes as well as initial navigation.
     *
     * @return array{enabled: bool, state: string, checked_at: int|null, collector: string}
     *
     * @throws QueryException If local history cannot be read.
     * @throws HttpException If the administrator no longer has the status-view permission.
     */
    #[Computed]
    public function metricsStatus(): array
    {
        abort_unless(self::canAccess(), 403);

        return app(ReadGameBridgeMetricsHistory::class)->status();
    }
}
