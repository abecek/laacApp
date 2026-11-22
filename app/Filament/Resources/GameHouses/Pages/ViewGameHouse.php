<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses\Pages;

use App\Application\GameHouse\ReadHouseOwnershipHistory;
use App\Filament\Resources\GameHouses\GameHouseResource;
use App\Filament\Resources\HouseAuctions\HouseAuctionResource;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

final class ViewGameHouse extends ViewRecord
{
    protected static string $resource = GameHouseResource::class;

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    protected function getHeaderActions(): array
    {
        $actions = [EditAction::make(), Action::make('ownershipHistory')->label('Ownership history')
            ->modalSubmitAction(false)
            ->modalContent(fn (GameHouse $record) => view('filament.game-houses.ownership-history', [
                'events' => app(ReadHouseOwnershipHistory::class)->getRecent($record),
            ]))];
        $house = $this->getRecord();
        assert($house instanceof GameHouse);
        $auction = $house->activeAuction;
        if ($auction === null) {
            return $actions;
        }

        foreach ([HouseAuctionResource::getApproveAction(), HouseAuctionResource::getCancelAction()] as $action) {
            $actions[] = $action->record($auction)
                ->arguments(['auctionId' => $auction->id])
                ->before(function (Action $action, array $arguments, HouseAuction $record): void {
                    if (($arguments['auctionId'] ?? null) !== $record->id) {
                        Notification::make()->title('The active auction changed. Review the current auction.')
                            ->warning()->send();
                        $action->cancel();
                    }
                })
                ->after(fn (HouseAuction $record) => $record->refresh());
        }

        return $actions;
    }
}
