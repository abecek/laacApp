<?php

declare(strict_types=1);

namespace App\Filament\Pages\Sections;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameHouse\Auctions\FreezeHouseAuctionTerms;
use App\Application\GameHouse\Auctions\HouseListingFee;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use InvalidArgumentException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Administrative configuration/probe composition.
 */
final readonly class HouseStatusSection
{
    public function __construct(private HouseConfiguration $configuration) {}

    /** Render local diagnostics only; never probe TFS as a side effect of loading an admin page. */
    public function make(): Section
    {
        try {
            $mode = $this->configuration->getMode();
            $this->configuration->getIntegerConfigValue('maximum_rows');
            $this->configuration->getIntegerConfigValue('per_page', 100);
            $this->configuration->getIntegerConfigValue('stale_after_seconds');
            $this->configuration->getNativePricePerSqm();
            $description = $mode === 'read' ? 'Read-only catalog. No bank patch or house bridge is required.'
                : 'Portal auctions require the native house market patch for the selected engine, house SQL and the house Lua handler. '
                    .'Run the explicit capability check before accepting bids. The bank patch alone is insufficient.';
            if ($mode === 'read_write') {
                app(FreezeHouseAuctionTerms::class)->freeze(new GameHouse(['size' => 1, 'town_id' => '0']));
            }
        } catch (InvalidArgumentException $exception) {
            $description = $exception->getMessage();
        }

        return Section::make('Houses')->headerActions([
            Action::make('checkHouseRuntime')
                ->label('Check house auction runtime')
                ->action($this->checkRuntime(...)),
            Action::make('checkHouseRentRuntime')->label('Check house rent runtime')->action($this->checkRent(...)),
        ])->schema([
            Text::make('House listing fees: '.(config('game-houses.sales.listing_fee_enabled') ? 'Enabled' : 'Disabled')),
            Text::make('LAAC rent: '.(config('game-houses.rent.enabled') ? 'Enabled' : 'Disabled')),
            Text::make('Public module: '.($this->configuration->isEnabled() ? 'Enabled' : 'Disabled')),
            Text::make('Scheduled synchronization: '.(config('game-houses.sync_enabled') ? 'Enabled' : 'Disabled')),
            Text::make($description),
            Text::make('Unsettled auctions: '.HouseAuction::query()->whereNotNull('active_house_id')->count()
                .'. Keep the bridge and scheduler running until all reservations and results are reconciled.'),
        ]);
    }

    private function checkRent(): void
    {
        abort_unless(app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SystemStatusView), 403);
        try {
            if ($this->configuration->getMode() !== 'read_write') {
                throw new GameBridgeException('House rent requires read_write mode.');
            }
            app(GameBridgeConnection::class)->requireOperation('house.rent.debit.v1',
                'House rent is unavailable. Verify the rent patch, bridge, and houseRentPeriod="never".');
            app(GameBridgeConnection::class)->requireOperation('house.repossess.v1');
        } catch (GameBridgeException $exception) {
            Notification::make()->title($exception->getMessage())->warning()->send();

            return;
        }
        Notification::make()->title('House rent and repossession are available.')->success()->send();
    }

    private function checkRuntime(): void
    {
        abort_unless(app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SystemStatusView), 403);
        try {
            foreach (['reserve', 'release', 'purchase'] as $operation) {
                app(GameBridgeConnection::class)->requireOperation('house.'.$operation.'.v1');
            }
        } catch (GameBridgeException $exception) {
            Notification::make()->title($exception->getMessage())->warning()->send();

            return;
        }
        try {
            foreach (['house.sale.reserve.v1', 'house.sale.settle.v1'] as $operation) {
                app(GameBridgeConnection::class)->requireOperation($operation);
            }
        } catch (GameBridgeException) {
            Notification::make()->title('Primary auctions are available. Player house sales are unavailable.')
                ->body('Check that the running TFS binary, house SQL, and Lua bridge support player sales.')
                ->warning()->send();

            return;
        }
        if (config('game-houses.sales.listing_fee_enabled')) {
            try {
                app(HouseListingFee::class)->requireOperations();
            } catch (GameBridgeException $exception) {
                Notification::make()->title($exception->getMessage())
                    ->body('Check the house listing fee patch and restart the Lua bridge.')->warning()->send();

                return;
            }
        }
        Notification::make()->title('Primary auctions and player house sales are available.')->success()->send();
    }
}
