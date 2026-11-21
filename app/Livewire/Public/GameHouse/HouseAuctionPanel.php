<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameHouse;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\Auctions\HouseAuctionLabels;
use App\Application\GameHouse\Auctions\PlaceHouseBid;
use App\Application\GameHouse\Auctions\ReadHouseAuctions;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameBridge\GameBridgeOperation;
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
    public ?string $commandId = null;

    public string $characterId = '';

    public string $amount = '';

    public ?string $feedback = null;

    #[Locked]
    public string $feedbackType = 'info';

    #[Locked]
    public ?int $historyAuctionId = null;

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
    public function submit(PlaceHouseBid $bids): void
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
            $command = $bids->place($user, $this->houseId, (int) $this->characterId, $this->amount);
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

    /**
     * @throws QueryException|ModelNotFoundException If the scoped house or private history cannot be read.
     * @throws InvalidArgumentException If write-mode pricing or configuration is malformed.
     */
    public function render(ReadHouseAuctions $auctions): View
    {
        $user = auth()->user();

        $actor = $user instanceof User ? $user : null;
        $data = $auctions->getDetail($this->houseId, $actor, $this->getPage('houseBidHistoryPage'));
        if ($this->historyAuctionId !== $data['historyAuctionId']) {
            $this->historyAuctionId = $data['historyAuctionId'];
            $this->resetPage('houseBidHistoryPage');
            $data = $auctions->getDetail($this->houseId, $actor);
        }

        return view('livewire.public.game-house.house-auction-panel', $data);
    }

    /**
     * Show source refusal next to the form instead of hiding the actionable cause in an admin journal.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Pure feature-specific presentation mapper.
     */
    private function setConfirmedFeedback(GameBridgeOperation $command): void
    {
        $this->feedbackType = $command->state === 'applied' ? 'success' : 'error';
        $this->feedback = $command->state === 'applied' ? 'Your bid has been accepted.'
            : HouseAuctionLabels::failure($command->result_code);
        $this->commandId = null;
    }
}
