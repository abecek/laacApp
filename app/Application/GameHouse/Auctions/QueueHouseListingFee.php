<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameHouse\HouseAuction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class QueueHouseListingFee
{
    /**
     * Record the immutable command in the transaction that advances the unpublished listing.
     *
     * @throws InvalidArgumentException If a listing has no fee or the requested phase is unknown.
     * @throws JsonException If the initial command payload cannot be encoded.
     * @throws QueryException If the next intent cannot be persisted.
     * @throws Throwable If an auction or command lifecycle listener fails.
     */
    public function queue(HouseAuction $auction, string $kind, ?string $priorPayload = null): void
    {
        $operation = HouseListingFee::OPERATIONS[$kind] ?? null;
        $fee = $auction->listing_fee;
        if ($fee === null || $operation === null || ($kind === 'fee_reserve') !== ($priorPayload === null)) {
            throw new InvalidArgumentException('Cannot queue a missing listing fee or unknown fee operation.');
        }
        $id = (string) Str::ulid();
        $house = $auction->house;
        $payload = $priorPayload ?? json_encode([
            'accountId' => (string) $auction->seller_account_id,
            'playerId' => (string) $auction->seller_guid,
            'reservationId' => $id,
            'amount' => (string) $fee['amount'],
            'houseId' => (string) $house->external_id,
            'houseSize' => (string) $fee['area'],
            'ownershipRevision' => (string) $auction->seller_ownership_revision,
            'auctionId' => (string) $auction->id,
        ], JSON_THROW_ON_ERROR);
        GameBridgeOperation::query()->create([
            ...$house->only(['server_key', 'driver_key', 'driver_profile']),
            'id' => $id,
            'user_id' => $auction->seller_user_id,
            'operation' => $operation,
            'payload' => $payload,
            'payload_hash' => hash('sha256', $payload),
            'expires_at' => time() + (in_array($kind, ['fee_release', 'fee_refund'], true) ? 86400 : 300),
        ]);
        $auction->actions()->create([
            'bridge_operation_id' => $id,
            'kind' => $kind,
            'amount' => $fee['amount'],
            'expected_ownership_revision' => $auction->seller_ownership_revision,
        ]);
        $auction->update(['pending_command_id' => $id]);
    }
}
