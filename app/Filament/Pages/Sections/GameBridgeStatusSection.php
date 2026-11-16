<?php

declare(strict_types=1);

namespace App\Filament\Pages\Sections;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBridge\ReadGameBridgeStatus;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Pages\GameBridgeMetricsHistory;
use App\Filament\Pages\SystemStatus;
use App\Livewire\Admin\GameBridgeTest;
use Filament\Actions\Action;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class GameBridgeStatusSection
{
    public function __construct(
        private readonly AdminPermissionChecker $permissions,
        private readonly ReadGameBridgeStatus $diagnostics,
    ) {}

    /** Keep source probing explicit; page rendering displays only local state or the previous safe probe result. */
    public function make(SystemStatus $page, bool $canProbe): Section
    {
        $enabled = filter_var(config('game-bridge.enabled'), FILTER_VALIDATE_BOOL);

        return Section::make('Game bridge')->key('gameBridge')->headerActions([
            Action::make('metricsHistory')->label('Metrics history')->url(GameBridgeMetricsHistory::getUrl()),
            Action::make('probeGameBridge')->label('Check bridge status')->visible($canProbe)
                ->action(
                    /**
                     * @throws AuthorizationException If privileged probe access has been revoked.
                     * @throws QueryException If current admin identity/permissions cannot be read.
                     */
                    function () use ($page): void {
                        $page->bridgeDiagnostic = $this->probe();
                    }
                ),
        ])->schema([
            Text::make('Bridge: '.($enabled ? 'Enabled' : 'Disabled'))
                ->badge()->color($enabled ? 'success' : 'danger'),
            Text::make('Ban writer: '.(string) config('game-account-bans.write_mode', 'bridge')),
            Text::make('Administrative character kick: '
                .(config('game-bridge.character_kick_enabled') === true ? 'Enabled' : 'Disabled')),
            // Header actions run after schema construction; resolve the current result at render time.
            Text::make(fn (): string => $page->bridgeDiagnostic['description'] ?? ($enabled
                ? 'Not probed; source tables and Lua are required.'
                : 'Game bridge is disabled. Set GAME_BRIDGE_ENABLED=true and refresh the configuration cache.')),
            Livewire::make(GameBridgeTest::class)->key('game-bridge-roundtrip-test')->visible($canProbe),
        ]);
    }

    /**
     * @return array{ready: bool, description: string}
     *
     * @throws AuthorizationException If a forged Livewire call bypasses the super-admin-only action visibility.
     * @throws QueryException If resolving current admin identity, roles or permissions fails.
     */
    public function probe(): array
    {
        if (! $this->permissions->currentCan(AdminPermissionKey::SystemStatusView)
            || ! $this->permissions->currentAdminUser()?->isSuperAdmin()) {
            throw new AuthorizationException;
        }

        return $this->diagnostics->read();
    }
}
