<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use Illuminate\Database\DatabaseManager;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class FinalizeHouseListingFee implements GameBridgeExpiryConsumerInterface, GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private HouseSalePolicy $sales,
        private PublishHouseSale $publisher,
        private QueueHouseListingFee $commands,
    ) {}

    /** Source looks up durable native receipts before denying an unexecuted expired command. */
    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        return in_array($operation->operation, HouseListingFee::OPERATIONS, true);
    }

    /** @throws Throwable If source verification, acknowledgement validation or local persistence fails; retry unchanged. */
    public function consume(GameBridgeOperation $operation): void
    {
        $action = HouseAuctionAction::query()->where('bridge_operation_id', $operation->id)->firstOrFail();
        if ($action->state !== 'pending') {
            return;
        }
        if ($operation->state === 'applied') {
            $this->assertReceipt($action, $operation);
            if (in_array($action->kind, ['fee_reserve', 'fee_capture'], true)) {
                $this->publisher->refreshHouses();
            }
        }
        $houseId = HouseAuction::query()->findOrFail($action->auction_id)->house_id;
        $this->database->connection('app')->transaction(function () use ($operation, $action, $houseId): void {
            $house = GameHouse::query()->lockForUpdate()->findOrFail($houseId);
            $auction = HouseAuction::query()->lockForUpdate()->findOrFail($action->auction_id);
            $action->refresh();
            if ($action->state !== 'pending') {
                return;
            }
            if ($auction->pending_command_id !== $operation->id || $auction->published_at !== null
                || $auction->state !== 'awaiting_listing_fee') {
                throw new HouseAuctionException('House listing fee evidence requires verification.');
            }
            $auction->setRelation('house', $house);
            $auction->update(['pending_command_id' => null]);
            $action->update(['state' => $operation->state, 'result_code' => $operation->result_code]);
            match ($operation->state) {
                'applied' => $this->apply($auction, $house, $action->kind, $operation->payload),
                'rejected' => $this->reject($auction, $action->kind, (string) $operation->result_code, $operation->payload),
                default => throw new HouseAuctionException('House listing fee evidence requires verification.'),
            };
            $operation->update(['finalized_at' => now(), 'last_error' => null]);
        }, 3);
    }

    /** @throws Throwable If publication or persistence of the next financial phase fails. */
    private function apply(HouseAuction $auction, GameHouse $house, string $kind, string $payload): void
    {
        if (in_array($kind, ['fee_release', 'fee_refund'], true)) {
            $this->close($auction, $auction->result_code ?? 'listing_fee_not_published');

            return;
        }
        $available = $this->sales->isCurrentOwnership($house, $auction) && $this->sales->canSellHouse($house);
        if (! $available) {
            $auction->update(['result_code' => 'source_changed']);
            $this->commands->queue($auction, $kind === 'fee_reserve' ? 'fee_release' : 'fee_refund', $payload);

            return;
        }
        if ($kind === 'fee_reserve') {
            $this->commands->queue($auction, 'fee_capture', $payload);

            return;
        }
        $this->publisher->publish($auction, $house, null);
    }

    /** @throws Throwable If rejection or the next return command cannot be recorded. */
    private function reject(HouseAuction $auction, string $kind, string $code, string $payload): void
    {
        if ($kind === 'fee_reserve') {
            $this->close($auction, $code);

            return;
        }
        if ($kind === 'fee_capture') {
            $auction->update(['result_code' => $code]);
            $this->commands->queue($auction, 'fee_release', $payload);

            return;
        }
        if ($code === 'expired') {
            // The source definitively rejected an unexecuted return. The obligation is still outstanding.
            $this->commands->queue($auction, $kind, $payload);

            return;
        }
        $auction->update(['state' => 'attention', 'result_code' => $code]);
    }

    /** @throws Throwable If the unpublished listing or its active slot cannot be closed. */
    private function close(HouseAuction $auction, string $code): void
    {
        $auction->update([
            'state' => 'cancelled',
            'active_house_id' => null,
            'finished_at' => now(),
            'result_code' => $code,
        ]);
    }

    /** @throws Throwable If the source receipt does not match the stored intent or the intent cannot be decoded. */
    private function assertReceipt(HouseAuctionAction $action, GameBridgeOperation $operation): void
    {
        $payload = json_decode($operation->payload, true, flags: JSON_THROW_ON_ERROR);
        $receipt = $operation->result_payload ?? [];
        $expectedState = match ($action->kind) {
            'fee_reserve' => 'held',
            'fee_capture' => 'captured',
            default => 'released',
        };
        if (($receipt['reservationState'] ?? null) !== $expectedState
            || ($payload['amount'] ?? null) !== (string) $action->amount
            || ($payload['auctionId'] ?? null) !== (string) $action->auction_id) {
            throw new HouseAuctionException('House listing fee evidence requires verification.');
        }
        foreach (['accountId', 'playerId', 'reservationId', 'amount', 'houseId', 'auctionId'] as $field) {
            if (! is_string($payload[$field] ?? null) || ($receipt[$field] ?? null) !== $payload[$field]) {
                throw new HouseAuctionException('House listing fee evidence requires verification.');
            }
        }
    }
}
