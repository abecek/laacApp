<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\ItemShop\ShopOrderState;
use App\Domain\ItemShop\ShopProductType;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\ItemShop\ShopOrder;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Throwable;

/** Settle points only from a terminal, source-confirmed delivery or refusal. */
final readonly class FinalizeShopDelivery implements GameBridgeExpiryConsumerInterface, GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private ShopPoints $points,
    ) {}

    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        return str_starts_with($operation->operation, 'delivery.');
    }

    /**
     * @throws GameBridgeException When the acknowledgement does not match the stored order.
     * @throws Throwable
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $this->database->connection('app')->transaction(function () use ($operation): void {
            $order = ShopOrder::query()->where('bridge_operation_id', $operation->id)->lockForUpdate()->firstOrFail();
            if ($order->state !== ShopOrderState::Pending) {
                return;
            }
            if (! in_array($operation->state, ['applied', 'rejected'], true)) {
                throw new GameBridgeException('Delivery needs a terminal source receipt.');
            }

            $state = $this->settle($order, $operation);

            $order->update([
                'state' => $state,
                'result_code' => $operation->result_code,
                'completed_at' => in_array($state, [ShopOrderState::Delivered, ShopOrderState::Failed], true) ? now() : null,
            ]);
            $operation->update(['finalized_at' => now(), 'last_error' => null]);
        }, 3);
    }

    /** Capture once and enqueue mail inside the caller's locked order transaction. */
    public function captureReservation(ShopOrder $order): void
    {
        $this->points->record($order->user_id, 'capture', -$order->points, -$order->points, $order->id);
        $buyer = User::query()->findOrFail($order->user_id);
        if ($buyer->hasVerifiedEmail()) {
            $this->database->connection('app')->table('shop_order_mail')->insert([
                'shop_order_id' => $order->id,
                'recipient' => $buyer->email,
                'locale' => $order->locale,
            ]);
        }
    }

    /** Capture or release the reservation only after definitive source evidence. */
    private function settle(ShopOrder $order, GameBridgeOperation $operation): ShopOrderState
    {
        if ($operation->state === 'applied') {
            $this->capture($order, $operation);

            return ShopOrderState::Delivered;
        }
        if ($operation->result_code === 'delivery_requires_review') {
            return ShopOrderState::Review;
        }
        if (in_array($operation->result_code, ['expired', 'depot_full'], true)) {
            return ShopOrderState::Retryable;
        }
        $this->points->record($order->user_id, 'release', 0, -$order->points, $order->id);

        return ShopOrderState::Failed;
    }

    /**
     * Record a verified delivery and refresh any account-level data provided by the source.
     *
     * @throws GameBridgeException When the receipt does not describe the original recipient and order.
     */
    private function capture(ShopOrder $order, GameBridgeOperation $operation): void
    {
        $receipt = $operation->result_payload ?? [];
        if (($receipt['deliveryId'] ?? null) !== $order->id
            || ($receipt['playerId'] ?? null) !== $order->character_id
            || ($receipt['accountId'] ?? null) !== $order->account_id) {
            throw new GameBridgeException('Delivery receipt does not match the confirmed shop order.');
        }
        $town = $receipt['townName'] ?? null;
        $order->town_name = is_string($town) ? $town : null;
        if (in_array($operation->operation, ['delivery.premium.v1', ShopProductType::Premium->getOperation()], true)) {
            $this->refreshPremiumExpiry($order, $receipt['premiumEndsAt'] ?? null);
        }
        $this->captureReservation($order);
    }

    /** Apply the confirmed expiry only to the same active link; older receipts cannot shorten it. */
    private function refreshPremiumExpiry(ShopOrder $order, mixed $receivedExpiry): void
    {
        if (! is_string($receivedExpiry) && ! is_int($receivedExpiry)) {
            return;
        }
        $expiry = filter_var($receivedExpiry, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($expiry === false) {
            return;
        }

        $scope = $order->only(['server_key', 'driver_key', 'driver_profile']);
        $link = UserGameAccountLink::query()->where($scope)
            ->where('user_id', $order->user_id)
            ->where('external_account_id', $order->account_id)
            ->where('status', GameAccountLinkStatus::Active)
            ->lockForUpdate()
            ->first();

        if ($link !== null && $link->only(array_keys($scope)) === $scope
            && $link->external_account_id === $order->account_id && ($link->premium_ends_at ?? 0) < $expiry) {
            $link->update(['premium_ends_at' => $expiry]);
        }
    }
}
