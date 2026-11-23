<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Domain\GameHouse\HouseRentPolicy;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseRentBill;
use Illuminate\Database\QueryException;
use Throwable;

final readonly class PrepareHouseRentBill
{
    public function __construct(
        private HouseRentConfiguration $configuration,
        private ResolveHouseRentPayer $payers,
        private HouseRentPolicy $policy,
    ) {}

    /**
     * Evaluate the same house and bill conditions used by manual submission.
     *
     * @throws QueryException If a pending possession case cannot be read.
     * @throws Throwable If lazy loading the bill invokes a failing model listener.
     */
    public function isManualPaymentAvailable(GameHouse $house): bool
    {
        $bill = $house->activeRentBill;

        return $this->configuration->isEnabled()
            && $house->source_missing_at === null
            && $house->owner_id !== null
            && ! $house->market_held
            && $bill !== null
            && $this->isCurrentBillPayable($house, $bill)
            && ! $this->hasPendingDisposition($house);
    }

    /**
     * Serialize payment with a pending change of ownership.
     *
     * @throws QueryException If possession cases cannot be read.
     */
    public function hasPendingDisposition(GameHouse $house): bool
    {
        return $house->possessionCases()->where('state', 'pending')->exists();
    }

    /**
     * Load the current bill under the house lock and prepare the next due bill if needed.
     *
     * @param  array<string, int>  $terms
     *
     * @throws QueryException If the bill or schedule cannot be read or persisted.
     * @throws Throwable If a model listener fails.
     */
    public function prepare(GameHouse $house, array $terms, bool $manual): ?HouseRentBill
    {
        $key = $this->payers->getOwnershipKey($house);
        $bill = HouseRentBill::query()->where('active_house_id', $house->id)->lockForUpdate()->first();
        if ($bill !== null && $bill->ownership_key === $key) {
            return $manual && ! $this->isCurrentBillPayable($house, $bill) ? null : $bill;
        }
        if ($bill?->pending_command_id !== null || $manual) {
            return null;
        }
        $bill?->update(['state' => 'superseded', 'active_house_id' => null, 'next_attempt_at' => null]);

        return $this->createDueBill($house, $key, $terms);
    }

    /** Check the ownership revision and payment window from a single rule. */
    private function isCurrentBillPayable(GameHouse $house, HouseRentBill $bill): bool
    {
        return $bill->ownership_key === $this->payers->getOwnershipKey($house)
            && $this->policy->isManualPaymentAllowed(
                $bill->state,
                $bill->protected_until,
                $bill->pending_command_id !== null,
                time(),
            );
    }

    /**
     * Start or preserve the ownership schedule before creating a due bill.
     *
     * @param  array<string, int>  $terms
     *
     * @throws QueryException If the bill or schedule cannot be read or persisted.
     * @throws Throwable If a model listener fails.
     */
    private function createDueBill(GameHouse $house, string $key, array $terms): ?HouseRentBill
    {
        $amount = $house->getEffectiveRent();
        if ($amount <= 0 || $amount > SetHouseRent::MAXIMUM) {
            return null;
        }
        if ($house->rent_ownership_key !== $key || $house->next_rent_at === null) {
            $initialDue = $house->rent_ownership_key === null ? $house->paid_until : 0;
            $house->update(
                [
                    'rent_ownership_key' => $key,
                    'next_rent_at' => $initialDue > time() ? $initialDue : time() + $terms['interval_seconds'],
                ]
            );

            return null;
        }
        if ($house->next_rent_at > time()) {
            return null;
        }

        return HouseRentBill::query()->create([
            ...$terms,
            'house_id' => $house->id,
            'active_house_id' => $house->id,
            'state' => 'due',
            'failures' => 0,
            'ownership_key' => $key,
            'amount' => $amount,
            'due_at' => $house->next_rent_at,
            'next_attempt_at' => $house->next_rent_at,
        ]);
    }
}
