<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\GameHouse\HouseAuctionHold;
use JsonException;

final readonly class AssertHouseAuctionReceipt
{
    /**
     * @throws HouseAuctionException If financial identity or confirmed values are missing or inconsistent.
     * @throws JsonException If immutable purchase evidence is malformed.
     */
    public function assert(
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
        $purchase = in_array($action->kind, ['purchase', 'buy_now'], true);
        $sale = in_array($command->operation, ['house.sale.reserve.v1', 'house.sale.settle.v1'], true);
        if ($purchase || $sale) {
            $payload = json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR);
            if ($purchase) {
                $this->assertOwnership($payload, $data, $hold);
            }
            if ($sale) {
                $this->assertSale($command->operation, $payload, $data);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<array-key, mixed>  $data
     *
     * @throws HouseAuctionException If the house or buyer does not match the intent.
     */
    private function assertOwnership(array $payload, array $data, HouseAuctionHold $hold): void
    {
        if (($data['houseId'] ?? null) !== $payload['houseId']
            || ($data['ownerId'] ?? null) !== $hold->external_character_id) {
            throw new HouseAuctionException('House ownership evidence requires verification.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<array-key, mixed>  $data
     *
     * @throws HouseAuctionException If the source escrow or payout cannot be matched to the immutable intent.
     */
    private function assertSale(string $operation, array $payload, array $data): void
    {
        if (($data['previousAmount'] ?? null) !== $payload['expectedHeld']) {
            throw new HouseAuctionException('House sale reservation evidence requires verification.');
        }
        if ($operation === 'house.sale.settle.v1') {
            $this->assertPayout($payload, $data);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<array-key, mixed>  $data
     *
     * @throws HouseAuctionException If the source payout cannot be matched to the immutable intent.
     */
    private function assertPayout(array $payload, array $data): void
    {
        $seller = $data['sellerGuid'] ?? null;
        $account = $data['sellerAccountId'] ?? null;
        if (! $this->isPositiveIdentifier($seller) || ! $this->isPositiveIdentifier($account)
            || ($data['listingRevision'] ?? null) !== $payload['listingRevision']
            || ($data['sellerGuildId'] ?? null) !== $payload['sellerGuildId']
            || ($data['guildId'] ?? null) !== $payload['guildId']) {
            throw new HouseAuctionException('House sale payout evidence requires verification.');
        }
        if ($payload['sellerGuildId'] === '0'
            && ($seller !== $payload['sellerGuid'] || $account !== $payload['sellerAccountId'])) {
            throw new HouseAuctionException('House sale payout evidence requires verification.');
        }
    }

    private function isPositiveIdentifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1;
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
            || (in_array($action->kind, ['reserve', 'buy_now'], true) && $timestamp > $command->expires_at)) {
            throw new HouseAuctionException('House operation time requires verification.');
        }
    }
}
