<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\ItemShop\Contracts\StandaloneParcelTransportInterface;
use App\Application\ItemShop\Data\StandaloneParcelRequest;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\ItemShop\ShopOrderState;
use App\Models\ItemShop\ShopOrder;
use Illuminate\Database\DatabaseManager;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") Eloquent queries. */
final readonly class StandaloneParcelDelivery
{
    public const string BACKEND = 'globalevent';

    public const string OPERATION = GameDriverCapability::StandaloneParcelDelivery->value;

    public function __construct(
        private GameDriverConfiguration $driver,
        private DatabaseManager $database,
        private StandaloneParcelConnection $parcels,
        private FinalizeShopDelivery $settlement,
        private ShopPoints $points,
    ) {}

    /** Reconcile scoped orders even after the operator switches the storefront back to the native bridge. */
    public function processPending(): void
    {
        $scope = $this->driver->scope();
        $orders = ShopOrder::query()->where('delivery_backend', self::BACKEND)
            ->where($scope)->whereIn('state', [ShopOrderState::Pending, ShopOrderState::Review]);
        $transport = null;
        foreach ($orders->select('id')->lazyById(100) as $order) {
            $transport ??= $this->parcels->transport();
            if ($transport === null) {
                return;
            }
            try {
                $this->database->connection('app')->transaction(
                    fn () => $this->process($order->id, $scope, $transport), 3,
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Serialize settlement and recheck the exact world identity under the order lock.
     *
     * @param  array<string, string>  $scope
     */
    private function process(string $id, array $scope, StandaloneParcelTransportInterface $transport): void
    {
        $order = ShopOrder::query()->lockForUpdate()->findOrFail($id);
        if ($order->only(array_keys($scope)) !== $scope
            || ! in_array($order->state, [ShopOrderState::Pending, ShopOrderState::Review], true)) {
            return;
        }
        $request = $this->request($order);
        $receipt = $request === null ? null : $transport->exchange($request, $order->attempts > 0);
        $order->attempts = 1;
        if ($receipt === null) {
            $order->state = ShopOrderState::Review;
            $order->result_code = 'parcel_envelope_mismatch';
            $order->save();

            return;
        }
        if ($receipt->state === 'delivered') {
            $this->settlement->captureReservation($order);
            $order->state = ShopOrderState::Delivered;
        } elseif ($receipt->state === 'refused') {
            $this->points->record($order->user_id, 'release', 0, -$order->points, $order->id);
            $order->state = ShopOrderState::Failed;
        } elseif ($receipt->state === 'review') {
            $order->state = ShopOrderState::Review;
        }
        $order->result_code = $receipt->resultCode;
        if (in_array($order->state, [ShopOrderState::Delivered, ShopOrderState::Failed], true)) {
            $order->completed_at = now();
        }
        $order->save();
    }

    /** Reconstruct the accepted parcel from the order snapshot, independently of current catalog edits. */
    private function request(ShopOrder $order): ?StandaloneParcelRequest
    {
        if ($order->character_id === null || $order->town_id === null) {
            return null;
        }
        $item = $order->lines()->sole()->definition['items'][0];

        return new StandaloneParcelRequest(
            $order->id, $order->server_key, $order->account_id, $order->character_id, $order->town_id,
            (int) $item['id'], (int) $item['count'], isset($item['action_id']) ? (int) $item['action_id'] : null,
        );
    }
}
