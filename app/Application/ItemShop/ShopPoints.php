<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Models\ItemShop\ShopPointEntry;
use App\Models\ItemShop\ShopWallet;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use Throwable;

/** All balance and reservation changes write one ledger entry under the wallet row lock.
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ShopPoints
{
    public function __construct(private DatabaseManager $database) {}

    /** @return array{available:int,reserved:int} */
    public function getBalance(int $userId): array
    {
        $wallet = ShopWallet::query()->find($userId);

        if ($wallet === null) {
            return ['available' => 0, 'reserved' => 0];
        }

        return ['available' => $wallet->balance - $wallet->reserved, 'reserved' => $wallet->reserved];
    }

    /**
     * Record a reservation, capture, release or audited adjustment.
     *
     * Pass a null payment revision to append the next revision for that payment and entry kind.
     *
     * @throws ValidationException When available points are insufficient.
     * @throws Throwable
     */
    public function record(
        int $userId,
        string $kind,
        int $balanceChange,
        int $reservedChange,
        ?string $orderId = null,
        ?int $adminId = null,
        ?string $reason = null,
        ?string $paymentId = null,
        ?int $paymentRevision = 0,
    ): void {
        $this->database->connection('app')->transaction(function () use (
            $userId, $kind, $balanceChange, $reservedChange, $orderId, $adminId, $reason, $paymentId, $paymentRevision,
        ): void {
            ShopWallet::query()->firstOrCreate(['user_id' => $userId]);
            $wallet = ShopWallet::query()->lockForUpdate()->findOrFail($userId);
            $balance = $wallet->balance + $balanceChange;
            $reserved = $wallet->reserved + $reservedChange;
            if ($balance < $reserved || $reserved < 0 || $balance > 1_000_000_000_000) {
                throw ValidationException::withMessages(['points' => __('The point balance cannot cover this change.')]);
            }
            $revision = $paymentRevision ?? $this->getNextPaymentRevision($paymentId, $kind);
            ShopPointEntry::query()->create([
                'user_id' => $userId,
                'admin_user_id' => $adminId,
                'shop_order_id' => $orderId,
                'shop_point_payment_id' => $paymentId,
                'payment_revision' => $revision,
                'kind' => $kind,
                'balance_change' => $balanceChange,
                'reserved_change' => $reservedChange,
                'reason' => $reason,
                'created_at' => now(),
            ]);
            $wallet->update(['balance' => $balance, 'reserved' => $reserved]);
        }, 3);
    }

    /** Allocate another revision under the wallet row lock, including after a restored dispute debit. */
    private function getNextPaymentRevision(?string $paymentId, string $kind): int
    {
        return (int) ShopPointEntry::query()
            ->where('shop_point_payment_id', $paymentId)
            ->where('kind', $kind)
            ->max('payment_revision') + 1;
    }
}
