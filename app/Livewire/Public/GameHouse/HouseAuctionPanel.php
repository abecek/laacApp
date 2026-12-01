<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameHouse;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\Auctions\HouseAuctionLabels;
use App\Application\GameHouse\Auctions\HouseListingFee;
use App\Application\GameHouse\Auctions\ManageHouseSale;
use App\Application\GameHouse\Auctions\PlaceHouseBid;
use App\Application\GameHouse\Auctions\ReadHouseAuctions;
use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\HouseQueries;
use App\Application\GameHouse\ReadHouseOwnership;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\HouseAuction;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Propagated exception imports add no runtime dependencies. */
final class HouseAuctionPanel extends Component
{
    use WithPagination;

    #[Locked]
    public int $houseId;

    #[Locked]
    public ?string $backUrl = null;

    #[Locked]
    public ?string $commandId = null;

    public string $characterId = '';

    public string $amount = '';

    public ?string $feedback = null;

    #[Locked]
    public string $feedbackType = 'info';

    #[Locked]
    public ?string $saleFailure = null;

    #[Locked]
    public ?int $historyAuctionId = null;

    /**
     * @var array{
     *     action: string, auctionId: int|null, revision: int, buyNowPrice: int|null,
     *     fee: array{mode: string, rate: int, area: int, amount: int}|null
     * }|null
     */
    #[Locked]
    public ?array $saleDialog = null;

    public string $minimumPrice = '';

    public string $buyNowPrice = '';

    public string $password = '';

    public string $code = '';

    public bool $confirmed = false;

    /**
     * The application owns authorization and financial orchestration; errors stay next to the confirmation CTA.
     *
     * @throws ValidationException If basic form fields are missing or malformed.
     * @throws GameDriverOperationException If the configured source driver cannot initialize.
     * @throws InvalidArgumentException If operator auction terms are invalid.
     * @throws QueryException|ModelNotFoundException|JsonException If a financial intent cannot be read or persisted.
     * @throws PDOException If the bid transaction cannot begin, commit or roll back.
     * @throws Throwable If cache, model or transaction lifecycle extensions propagate another failure.
     */
    public function submit(PlaceHouseBid $bids, ?int $auctionId = null, ?int $revision = null): void
    {
        $this->resetValidation();
        $this->feedback = null;
        $this->feedbackType = 'info';
        $this->validate([
            'characterId' => 'required|integer|min:1', 'amount' => 'required|regex:/^[1-9][0-9]{0,18}$/D',
        ]);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            $expectedListing = $revision === null ? null : [$auctionId, $revision];
            $command = $bids->place($user, $this->houseId, (int) $this->characterId, $this->amount, $expectedListing);
            $this->commandId = $command->id;
            $this->feedback = 'Your bid is awaiting game confirmation. Funds are not yet confirmed.';
            if ($command->finalized_at !== null) {
                $this->setConfirmedFeedback($command);
            }
        } catch (HouseAuctionException|GameBridgeException $exception) {
            $this->addError('bid', __($exception->getMessage()));
        }
    }

    /**
     * Poll only the actor's locked command; polling can reconcile without depending on a scheduler round-trip.
     *
     * @throws QueryException|ModelNotFoundException If an owned command or reconciliation diagnostic is unavailable.
     * @throws Throwable If reconciliation model listeners or diagnostic extensions fail.
     */
    public function refreshStatus(ReconcileGameBridgeOperation $reconcile): void
    {
        if ($this->commandId === null) {
            return;
        }
        $command = GameBridgeOperation::query()->where('user_id', auth()->id())->find($this->commandId);
        if ($command === null) {
            return;
        }
        $reconcile->run($command);
        $command->refresh();
        if ($command->finalized_at !== null) {
            $this->setConfirmedFeedback($command);
        }
    }

    /** @throws Throwable If the requested action or current publication is unavailable. */
    public function openSaleAction(string $action, ReadHouseAuctions $auctions, HouseListingFee $fees): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && in_array($action, ['list', 'cancel', 'buy'], true), 403);
        $data = $auctions->getDetail($this->houseId, $user);
        abort_unless(match ($action) {
            'buy' => $data['canBuyNow'],
            'cancel' => $data['canManageSale'] && $data['auction']?->active_house_id !== null,
            default => $data['canManageSale'],
        }, 403);
        $this->closeSaleAction();
        if ($action === 'list' && $data['saleListingAvailableAt'] !== null) {
            return;
        }
        try {
            $fee = $action === 'list' && $data['auction'] === null ? $fees->quote($data['house']) : null;
            $this->fillSaleDialog($action, $data['auction'], $data['seller']);
            $this->saleDialog['fee'] = $fee;
        } catch (HouseAuctionException $exception) {
            $this->feedback = $exception->getMessage();
            $this->feedbackType = 'error';
        }
    }

    /** Clear transient confirmation and credentials whenever the modal is dismissed. */
    public function closeSaleAction(): void
    {
        $this->resetValidation();
        $this->reset('saleDialog', 'password', 'code', 'confirmed',
            'minimumPrice', 'buyNowPrice', 'saleFailure');
    }

    /**
     * Apply a confirmed action and display expected market or bridge rejections.
     *
     * @throws GameDriverOperationException If the active game driver cannot initialize.
     * @throws InvalidArgumentException If the source scope or sale mode is invalid.
     * @throws QueryException If scoped records or synchronization diagnostics cannot be persisted.
     * @throws Throwable If credential verification or a framework lifecycle hook fails.
     */
    public function confirmSaleAction(ManageHouseSale $sales, PlaceHouseBid $bids): void
    {
        $this->resetValidation();
        $this->saleFailure = null;
        $this->validate(['confirmed' => 'accepted', 'characterId' => 'required|integer|min:1',
            'password' => 'required|string', 'code' => 'string|max:32']);
        $user = auth()->user();
        $dialog = $this->saleDialog;
        abort_unless($user instanceof User && $dialog !== null
            && array_key_exists('auctionId', $dialog)
            && in_array($dialog['action'], ['list', 'cancel', 'buy'], true), 403);
        try {
            $this->applySaleAction($user, $sales, $bids, $dialog);
            $this->closeSaleAction();
        } catch (HouseAuctionException|GameBridgeException $exception) {
            $this->saleFailure = __($exception->getMessage());
            $this->addError('sale', $this->saleFailure);
        } finally {
            $this->reset('password', 'code');
        }
    }

    /**
     * @param  array{
     *     action: string, auctionId: int|null, revision: int, buyNowPrice: int|null,
     *     fee: array{mode: string, rate: int, area: int, amount: int}|null
     * }  $dialog
     *
     * @throws HouseAuctionException If the selected action is no longer available.
     * @throws GameBridgeException If a required operation is unavailable.
     * @throws GameDriverOperationException If the active game driver cannot initialize.
     * @throws InvalidArgumentException If the source scope or sale mode is invalid.
     * @throws QueryException If scoped records or synchronization diagnostics cannot be persisted.
     * @throws Throwable If credential verification or a framework lifecycle hook fails.
     */
    private function applySaleAction(User $user, ManageHouseSale $sales, PlaceHouseBid $bids, array $dialog): void
    {
        if ($dialog['action'] === 'buy') {
            $command = $bids->buyNow($user, $this->houseId, (int) $this->characterId, $dialog['revision'],
                $this->password, $this->code, $dialog['auctionId']);
            $this->commandId = $command->id;
            $this->feedbackType = 'info';
            $this->feedback = 'Your purchase is awaiting game confirmation.';
            if ($command->finalized_at !== null) {
                $this->setConfirmedFeedback($command);
            }

            return;
        }
        if ($dialog['action'] === 'cancel') {
            $sales->cancel($user, $this->houseId, (int) $this->characterId, $this->password, $this->code,
                [$dialog['auctionId'], $dialog['revision']]);
            $this->feedbackType = 'success';
            $this->feedback = 'House sale cancelled.';

            return;
        }
        $auction = $sales->list($user, $this->houseId, (int) $this->characterId,
            $this->minimumPrice, $this->buyNowPrice, $this->password, $this->code,
            [$dialog['auctionId'], $dialog['revision']], $dialog['fee']);
        $this->feedbackType = $auction->state === 'open' ? 'success' : 'info';
        $this->feedback = match ($auction->state) {
            'awaiting_listing_fee' => null,
            'awaiting_approval' => 'The sale is awaiting administrator approval.',
            default => 'Your house is listed for sale.',
        };
    }

    /**
     * @throws QueryException|ModelNotFoundException If the scoped house or private history cannot be read.
     * @throws InvalidArgumentException If write-mode pricing or configuration is malformed.
     */
    public function render(
        ReadHouseAuctions $auctions,
        ReadHouseOwnership $ownership,
        HouseQueries $presentation,
        HouseConfiguration $configuration,
    ): View {
        $user = auth()->user();

        $actor = $user instanceof User ? $user : null;
        $data = $auctions->getDetail($this->houseId, $actor, $this->getPage('houseBidHistoryPage'));
        if ($this->historyAuctionId !== $data['historyAuctionId']) {
            $this->historyAuctionId = $data['historyAuctionId'];
            $this->resetPage('houseBidHistoryPage');
            $data = $auctions->getDetail($this->houseId, $actor);
        }

        $house = $data['house'];
        $staleAfterSeconds = $configuration->getIntegerConfigValue('stale_after_seconds');

        return view('livewire.public.game-house.house-detail', [
            ...$data,
            'presentation' => $presentation,
            'owner' => $ownership->getPublicOwner($house),
            'stale' => $house->observed_at->lt(now()->subSeconds($staleAfterSeconds)),
        ]);
    }

    /** Set confirmation data for the specific active offer shown to the seller or buyer. */
    private function fillSaleDialog(string $action, ?HouseAuction $auction, ?GameCharacter $seller): void
    {
        $this->saleDialog = ['action' => $action, 'auctionId' => null, 'revision' => 0, 'buyNowPrice' => null, 'fee' => null];
        if ($auction !== null && $auction->market === 'resale' && $auction->active_house_id !== null) {
            $this->saleDialog['auctionId'] = $auction->id;
            $this->saleDialog['revision'] = $auction->listing_revision;
            $this->saleDialog['buyNowPrice'] = $auction->buy_now_price;
            $this->minimumPrice = (string) $auction->terms['minimumPrice'];
            $this->buyNowPrice = (string) $auction->buy_now_price;
        }
        if ($action !== 'buy' && $seller !== null) {
            $this->characterId = (string) $seller->id;
        }
    }

    /**
     * Show source refusal next to the form instead of hiding the actionable cause in an admin journal.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Pure feature-specific presentation mapper.
     */
    private function setConfirmedFeedback(GameBridgeOperation $command): void
    {
        $this->feedbackType = $command->state === 'applied' ? 'success' : 'error';
        $this->feedback = $command->state === 'applied'
            ? ($command->operation === 'house.sale.settle.v1' ? 'Your house purchase is complete.'
                : 'Your bid has been accepted.')
            : HouseAuctionLabels::failure($command->result_code);
        $this->commandId = null;
    }
}
