<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\GameDelivery\QueueGameDelivery;
use App\Domain\ItemShop\ShopOrderState;
use App\Models\ItemShop\ShopOrder;
use App\Models\ItemShop\ShopOrderLine;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;

/** Submit orders in bounded batches independently of HTTP request and mail execution.
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class DispatchShopOrders
{
    public function __construct(
        private DatabaseManager $database,
        private QueueGameDelivery $delivery,
        private ShopAvailability $availability,
    ) {}

    public function run(): void
    {
        $orders = ShopOrder::query()->where('state', ShopOrderState::Pending)
            ->whereNull('bridge_operation_id')->orderBy('created_at')->limit(100)->pluck('id');
        if ($orders->isEmpty()) {
            return;
        }
        $operations = $this->availability->getOperations();
        if ($operations === []) {
            return;
        }

        foreach ($orders as $id) {
            $this->dispatch($id, $operations);
        }
    }

    /** @throws ValidationException If the order has no confirmed retryable error. */
    public function retry(string $id, ?int $administrator = null): void
    {
        $this->database->connection('app')->transaction(function () use ($id, $administrator): void {
            $order = ShopOrder::query()->lockForUpdate()->findOrFail($id);
            if ($order->state !== ShopOrderState::Retryable || $order->attempts === 0) {
                throw ValidationException::withMessages(['order' => __('This delivery cannot be retried.')]);
            }
            $order->update([
                'state' => ShopOrderState::Pending,
                'bridge_operation_id' => null,
                'retry_admin_id' => $administrator,
            ]);
        }, 3);
    }

    /** @param list<string> $operations */
    private function dispatch(string $id, array $operations): void
    {
        $this->database->connection('app')->transaction(function () use ($id, $operations): void {
            $order = ShopOrder::query()->lockForUpdate()->findOrFail($id);
            if ($order->state !== ShopOrderState::Pending || $order->bridge_operation_id !== null) {
                return;
            }
            $line = $order->lines()->sole();
            // Orders confirmed against a character retain their original delivery protocol.
            $operation = ! $line->type->requiresCharacter() && $order->character_id !== null
                ? 'delivery.premium.v1' : $line->type->getOperation();
            if (! in_array($operation, $operations, true)) {
                return;
            }
            $command = $this->delivery->queue(
                $order->only(['server_key', 'driver_key', 'driver_profile']),
                $order->user_id,
                $operation,
                [
                    'deliveryId' => $order->id,
                    'accountId' => $order->account_id,
                    ...($order->character_id === null ? [] : ['playerId' => $order->character_id]),
                    ...$this->getDeliveryFields($order, $line),
                ],
            );
            $order->deliveryAttempts()->create([
                'bridge_operation_id' => $command,
                'admin_user_id' => $order->getAttribute('retry_admin_id'),
                'created_at' => now(),
            ]);
            $order->update(['bridge_operation_id' => $command, 'attempts' => $order->attempts + 1]);
        }, 3);
    }

    /** @return array<string, string> Only validated order attributes enter the native protocol. */
    private function getDeliveryFields(ShopOrder $order, ShopOrderLine $line): array
    {
        $definition = $line->definition;
        if ($line->type->isParcel()) {
            $lines = $definition['items'];
            $encoded = array_map(fn (array $item): string => implode(':', [
                $item['id'], $item['count'], isset($item['action_id']) ? (string) (int) $item['action_id'] : '',
            ]), $lines);

            return [
                'townId' => (string) $order->town_id,
                'containerId' => (string) ($definition['container_id'] ?? 0),
                'quantity' => (string) $line->quantity,
                'items' => implode(';', $encoded),
            ];
        }

        return [
            'value' => (string) ($definition['id'] ?? $definition['days'] * $line->quantity),
            ...($order->character_id === null ? [] : ['addon' => (string) ($definition['addon'] ?? 0)]),
        ];
    }
}
