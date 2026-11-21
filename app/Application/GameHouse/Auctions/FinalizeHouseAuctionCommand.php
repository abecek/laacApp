<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameHouse\HouseAuctionException;
use App\Domain\GameHouse\HouseBidPolicy;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\GameHouse\HouseAuctionHold;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Propagated exception imports add no runtime dependencies.
 */
final readonly class FinalizeHouseAuctionCommand implements
    GameBridgeExpiryConsumerInterface,
    GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private HouseBidPolicy $bids,
        private RecordHouseOutbidMail $outbidMail,
    ) {}

    /** Source handlers consult durable native receipts before refusing any unexecuted expired envelope. */
    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        return in_array($operation->operation, ['house.reserve.v1', 'house.release.v1', 'house.purchase.v1'], true);
    }

    /**
     * Consume only terminal, identity-matched native receipts. Never move source funds in an acknowledgement.
     *
     * @throws HouseAuctionException If an apparent success lacks the expected exact financial evidence.
     * @throws JsonException If immutable purchase evidence is malformed.
     * @throws QueryException|ModelNotFoundException If a recorded financial intent cannot be read or updated.
     * @throws PDOException If confirmation cannot begin, commit or roll back its application transaction.
     * @throws Throwable If the application transaction, model listeners or persistence fail; retry unchanged.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $this->database->connection('app')->transaction(function () use ($operation): void {
            $action = HouseAuctionAction::query()
                ->where('bridge_operation_id', $operation->id)
                ->firstOrFail();
            $auction = HouseAuction::query()
                ->lockForUpdate()
                ->findOrFail($action->auction_id);
            $action->refresh();
            if ($action->state !== 'pending') {
                return;
            }
            $hold = HouseAuctionHold::query()
                ->lockForUpdate()
                ->findOrFail($action->hold_id);
            if ($operation->state === 'applied') {
                $this->assertReceipt($action, $hold, $operation);
                $this->applyConfirmation($auction, $hold, $action, $operation->result_payload ?? []);
            }
            if ($operation->state === 'rejected') {
                $this->handleRejection($auction, $hold, $action, (string) $operation->result_code);
            }
            $action->update(['state' => $operation->state, 'result_code' => $operation->result_code]);
            if ($auction->pending_command_id === $operation->id) {
                $auction->update(['pending_command_id' => null]);
            }
            $operation->update(['finalized_at' => now(), 'last_error' => null]);
        }, 3);
    }

    /**
     * @throws HouseAuctionException If financial identity or confirmed values are missing or inconsistent.
     * @throws JsonException If immutable purchase evidence is malformed.
     */
    private function assertReceipt(
        HouseAuctionAction $action,
        HouseAuctionHold $hold,
        GameBridgeOperation $command,
    ): void {
        $data = $command->result_payload ?? [];
        $this->assertEnvelopeEvidence($action, $hold, $command);
        if (! is_string($data['recordedAt'] ?? null) || ! ctype_digit($data['recordedAt'])
            || (int) $data['recordedAt'] > time() + 5) {
            throw new HouseAuctionException('House operation evidence requires verification.');
        }
        $this->assertRecordedTime($action, $command, (int) $data['recordedAt']);
        if ($action->kind === 'purchase') {
            $payload = json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR);
            if (($data['houseId'] ?? null) !== $payload['houseId']
                || ($data['ownerId'] ?? null) !== $hold->external_character_id) {
                throw new HouseAuctionException('House ownership evidence requires verification.');
            }
        }
    }

    /** @throws HouseAuctionException If a terminal reply belongs to a different financial obligation. */
    private function assertEnvelopeEvidence(
        HouseAuctionAction $action,
        HouseAuctionHold $hold,
        GameBridgeOperation $command,
    ): void {
        $data = $command->result_payload ?? [];
        if ($command->result_code !== 'completed' || ($data['reservationId'] ?? null) !== $hold->reservation_id
            || ($data['amount'] ?? null) !== (string) $action->amount) {
            throw new HouseAuctionException('House operation evidence requires verification.');
        }
    }

    /** @throws HouseAuctionException If source timestamps contradict the command's authorization window. */
    private function assertRecordedTime(
        HouseAuctionAction $action,
        GameBridgeOperation $command,
        int $timestamp,
    ): void {
        if ($timestamp < $command->created_at->timestamp - 5
            || ($action->kind === 'reserve' && $timestamp > $command->expires_at)) {
            throw new HouseAuctionException('House operation time requires verification.');
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws QueryException If confirmed financial state or an outbid mail intent cannot be persisted.
     * @throws Throwable If model lifecycle extensions fail in the owning confirmation transaction.
     */
    private function applyConfirmation(
        HouseAuction $auction,
        HouseAuctionHold $hold,
        HouseAuctionAction $action,
        array $data,
    ): void {
        if ($action->kind === 'reserve') {
            $old = HouseAuctionHold::query()->find($auction->leading_hold_id);
            if ($old !== null && $old->id !== $hold->id) {
                $old->update(['state' => 'refund_pending']);
                $this->outbidMail->record($auction, $old, $action->amount);
            }
            $recordedAt = (int) $data['recordedAt'];
            $start = $auction->started_at->timestamp ?? $recordedAt;
            $end = $auction->ends_at->timestamp ?? $start + (int) $auction->terms['durationSeconds'];
            $cap = $auction->maximum_ends_at->timestamp ?? $end + (int) $auction->terms['extensionCapSeconds'];
            $end = $this->bids->calculateDeadline($end, $recordedAt, (int) $auction->terms['antiSnipingSeconds'], $cap);
            $hold->update([
                'state' => 'leading',
                'amount' => $action->amount,
                'guild_external_id' => ($data['guildId'] ?? '0') === '0' ? null : (string) $data['guildId'],
            ]);
            $auction->update([
                'state' => 'open',
                'leading_hold_id' => $hold->id,
                'started_at' => Carbon::createFromTimestampUTC($start),
                'ends_at' => Carbon::createFromTimestampUTC($end),
                'maximum_ends_at' => Carbon::createFromTimestampUTC($cap),
            ]);
        }
        if ($action->kind === 'release') {
            $hold->update(['state' => 'released']);
        }
        if ($action->kind === 'purchase') {
            $hold->update(['state' => 'captured']);
            $house = $auction->house;
            $house->update([
                'owner_id' => $hold->external_character_id,
                'owner_kind' => 'character',
                'representative_id' => $hold->external_character_id,
                'guild_external_id' => $hold->guild_external_id,
                'first_purchase_price' => $house->first_purchase_price ?? $hold->amount,
                'acquisition_price' => $hold->amount,
                'observed_at' => now(),
            ]);
            $auction->update([
                'state' => 'settled',
                'active_house_id' => null,
                'finished_at' => now(),
                'result_code' => 'purchased',
            ]);
        }
    }

    /** A confirmed refusal may release local locks; a timeout never reaches this branch. */
    private function handleRejection(
        HouseAuction $auction,
        HouseAuctionHold $hold,
        HouseAuctionAction $action,
        string $code,
    ): void {
        if ($action->kind === 'reserve' && $hold->amount === 0) {
            $hold->update(['state' => 'rejected']);
            if ($auction->leading_hold_id === null) {
                $auction->update([
                    'state' => 'cancelled',
                    'active_house_id' => null,
                    'finished_at' => now(),
                    'result_code' => $code,
                ]);
            }
        }
        if ($action->kind === 'purchase' && $code !== 'expired') {
            $hold->update(['state' => 'refund_pending']);
            $auction->update(['state' => 'refunding', 'result_code' => $code]);
        }
        if ($action->kind === 'release' && $code !== 'expired') {
            $hold->update(['state' => 'attention']);
            $auction->update(['state' => 'attention', 'result_code' => $code]);
        }
    }
}
