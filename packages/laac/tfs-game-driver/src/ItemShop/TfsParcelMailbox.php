<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\ItemShop;

use App\Application\ItemShop\Contracts\StandaloneParcelTransportInterface;
use App\Application\ItemShop\Data\StandaloneParcelReceipt;
use App\Application\ItemShop\Data\StandaloneParcelRequest;
use Illuminate\Database\Connection;

/** Transport for the stock 8.60 GlobalEvent's single-item parcel protocol. */
final readonly class TfsParcelMailbox implements StandaloneParcelTransportInterface
{
    public function __construct(private Connection $connection) {}

    public function hasHeartbeat(string $server): bool
    {
        return $this->connection->table('laac_parcel_consumers')
            ->where('server_key', $server)
            ->where('protocol', 1)
            ->whereBetween('heartbeat', [time() - 30, time() + 5])
            ->exists();
    }

    /** The address label occupies one slot in a stock ten-slot parcel. */
    public function supportsUnits(int $units): bool
    {
        return $units >= 1 && $units <= 9;
    }

    /** The stock depot locker format reserves parent IDs from 100 for nested items. */
    public function supportsTown(int $townId): bool
    {
        return $townId >= 1 && $townId < 100;
    }

    /** Read or create the same source envelope across process or connection failures. */
    public function exchange(StandaloneParcelRequest $request, bool $submitted): ?StandaloneParcelReceipt
    {
        $envelope = [
            'delivery_id' => $request->orderId, 'server_key' => $request->serverKey,
            'account_id' => $request->accountId, 'player_id' => $request->characterId, 'town_id' => $request->townId,
            'item_id' => $request->itemId, 'units' => $request->units, 'action_id' => $request->actionId,
        ];
        $table = $this->connection->table('laac_parcel_deliveries');
        if (! $submitted) {
            $table->insertOrIgnore($envelope);
        }
        $receipt = $table->where('delivery_id', $request->orderId)->first();
        if ($receipt === null) {
            return null;
        }
        foreach ($envelope as $field => $value) {
            if (($receipt->{$field} === null) !== ($value === null)
                || (string) $receipt->{$field} !== (string) $value) {
                return null;
            }
        }

        return new StandaloneParcelReceipt($receipt->state, $receipt->result_code);
    }
}
