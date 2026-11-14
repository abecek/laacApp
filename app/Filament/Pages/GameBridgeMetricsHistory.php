<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBridge\ReadGameBridgeMetricsHistory;
use App\Domain\Auth\AdminPermissionKey;
use Filament\Pages\Page;
use Illuminate\Database\QueryException;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** @SuppressWarnings("PHPMD.LongVariable") Filament's inherited navigation property name is fixed. */
final class GameBridgeMetricsHistory extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.game-bridge-metrics-history';

    protected ?string $heading = 'Game bridge metrics history';

    public string $range = '1h';

    /** Reuse the technical status permission for local-only operational history. */
    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SystemStatusView);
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
