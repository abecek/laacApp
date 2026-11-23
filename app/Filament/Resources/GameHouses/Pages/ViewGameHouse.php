<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses\Pages;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\ReadHouseOwnershipHistory;
use App\Application\GameHouse\Rent\HouseRentConfiguration;
use App\Application\GameHouse\Rent\ReadGuildHousePremium;
use App\Application\GameHouse\Rent\ResolveGuildHousePremiumReview;
use App\Application\GameHouse\Rent\ResolveGuildHouseRentReview;
use App\Filament\Resources\GameHouses\GameHouseResource;
use App\Filament\Resources\HouseAuctions\HouseAuctionResource;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HousePossessionCase;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use Livewire\Attributes\Computed;
use PDOException;
use Throwable;

/**
 * @property-read array{case: HousePossessionCase|null} $guildPremiumView
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Composes house, auction and rent-review controls.
 */
final class ViewGameHouse extends ViewRecord
{
    protected static string $resource = GameHouseResource::class;

    /**
     * Restore the owner and guild names selected by the resource query after Livewire reloads the model.
     *
     * @throws ModelNotFoundException If the house no longer exists in the configured source.
     */
    public function hydrate(): void
    {
        parent::hydrate();

        $house = $this->getRecord();
        assert($house instanceof GameHouse);

        $this->record = $this->resolveRecord($house->id);
    }

    /**
     * Share the current premium case between the action, infolist and template for this request.
     *
     * @return array{case: HousePossessionCase|null}
     *
     * @throws QueryException If the house's current guild or premium case cannot be read.
     * @throws Throwable If a model retrieval listener fails.
     */
    #[Computed]
    public function guildPremiumView(): array
    {
        $house = $this->getRecord();
        assert($house instanceof GameHouse);

        $case = app(HouseRentConfiguration::class)->isOwnershipPremiumRequired()
            ? app(ReadGuildHousePremium::class)->getCurrent($house)
            : null;

        return ['case' => $case];
    }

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
        if ($house->activeRentBill?->state === 'review' && GameHouseResource::canEdit($house)
            && ! $house->possessionCases()->where('state', 'pending')->exists()) {
            $actions[] = $this->getGuildRentReviewAction($house);
        }
        $premiumAction = $this->getGuildPremiumReviewAction($house);
        if ($premiumAction !== null) {
            $actions[] = $premiumAction;
        }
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

    /**
     * Expose the premium decision only for this house's current open case.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Keep the action under the resource's edit permission.
     */
    private function getGuildPremiumReviewAction(GameHouse $house): ?Action
    {
        if (! GameHouseResource::canEdit($house) || $house->market_held) {
            return null;
        }
        $case = $this->guildPremiumView['case'];
        if ($case?->state !== 'review') {
            return null;
        }

        return Action::make('reviewGuildPremium')->label('Review guild house premium')
            ->visible(function () use ($case): bool {
                $current = $this->guildPremiumView['case'];

                return $current?->state === 'review' && $current->id === $case->id;
            })
            ->arguments(['caseId' => $case->id])
            ->schema($this->getReviewSchema([
                'extend' => 'Extend premium protection',
                'close' => 'Close premium review',
                'repossess' => 'Repossess guild house',
            ]))
            ->action(function (Action $action, array $data, array $arguments) use ($house): void {
                $this->submitReview($action, $house, fn () => app(ResolveGuildHousePremiumReview::class)->resolve(
                    $house->id, (int) ($arguments['caseId'] ?? 0), (string) $data['decision'], (string) $data['reason'],
                ), 'Guild house premium review updated.');
            });
    }

    /** Expose only audited guild rent review decisions. */
    private function getGuildRentReviewAction(GameHouse $house): Action
    {
        return Action::make('reviewGuildRent')->label('Review guild house rent')
            ->arguments(['billId' => $house->activeRentBill?->id])
            ->schema($this->getReviewSchema([
                'extend' => 'Extend payment protection',
                'waive' => 'Cancel overdue bill',
                'repossess' => 'Repossess guild house',
            ]))
            ->action(function (Action $action, array $data, array $arguments) use ($house): void {
                $this->submitReview($action, $house, fn () => app(ResolveGuildHouseRentReview::class)->resolve(
                    $house->id, (string) $data['decision'], (string) $data['reason'], (int) ($arguments['billId'] ?? 0),
                ), 'Guild house rent review updated.');
            });
    }

    /**
     * Use the same audit and destructive confirmation fields for both decisions.
     *
     * @param  array<string, string>  $decisions
     * @return list<Select|Textarea|Checkbox>
     */
    private function getReviewSchema(array $decisions): array
    {
        return [
            Select::make('decision')->options($decisions)->required()->live(),
            Textarea::make('reason')->label('Audit reason')->required()->maxLength(1000),
            Checkbox::make('confirm_repossession')
                ->label('I confirm that the house will return to the primary market and its movable items '
                    .'will go to the current guild leader.')
                ->visible(fn (Get $get): bool => $get('decision') === 'repossess')
                ->rule('accepted', fn (Get $get): bool => $get('decision') === 'repossess'),
        ];
    }

    /**
     * Display the native operation outcome separately from an immediate local decision.
     *
     *
     * @param  callable(): ?GameBridgeOperation  $resolve
     *
     * @throws Halt If validation stops the submitted action.
     * @throws AuthorizationException If the administrator lacks house management permission.
     * @throws GameDriverOperationException If the configured game driver cannot initialize.
     * @throws InvalidArgumentException If the house scope or rent configuration is invalid.
     * @throws JsonException If the repossession payload or audit cannot be encoded.
     * @throws ModelNotFoundException If the house or pending command disappears.
     * @throws QueryException If review state or reconciliation diagnostics cannot be read or persisted.
     * @throws PDOException If the review transaction cannot begin, commit, or roll back.
     * @throws Throwable If a transaction, model, or notification lifecycle listener fails.
     */
    private function submitReview(Action $action, GameHouse $house, callable $resolve, string $success): void
    {
        try {
            $command = $resolve();
        } catch (ValidationException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
            $action->halt();

            return;
        }
        $house->refresh();
        unset($this->guildPremiumView);
        if ($command === null) {
            Notification::make()->title($success)->success()->send();

            return;
        }
        if ($command->state === 'rejected') {
            Notification::make()->title('TFS rejected the repossession.')->body($command->result_code)
                ->warning()->send();

            return;
        }
        if ($command->finalized_at !== null) {
            Notification::make()->title('Guild house returned to the primary market.')->success()->send();

            return;
        }
        Notification::make()->title('Guild house repossession is awaiting TFS confirmation.')
            ->body($command->id)->info()->send();
    }
}
