<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionHold;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class FinalizeHouseSaleEffects
{
    public function __construct(
        private RecordHouseSaleNotice $notices,
        private RecordHouseOutbidMail $outbidMail,
    ) {}

    /** @throws QueryException|Throwable If confirmed post-sale obligations cannot be saved. */
    public function recordSettlement(
        HouseAuction $auction,
        HouseAuctionHold $buyer,
        string $sellerAccount,
        int $amount,
    ): void {
        $old = HouseAuctionHold::query()->find($auction->leading_hold_id);
        if ($old !== null && $old->id !== $buyer->id) {
            $old->update(['state' => 'refund_pending']);
            $this->outbidMail->record($auction, $old, $amount);
        }
        $this->notices->recordAccount($auction, $buyer->external_account_id, 'purchase');
        $this->notices->recordAccount($auction, $sellerAccount, 'sale');
    }

    /** @throws QueryException|Throwable If a refused purchase cannot return its winning reservation. */
    public function recordFailedPurchase(HouseAuction $auction): void
    {
        $this->notices->cancel($auction);
    }

    /** @throws QueryException|Throwable If a confirmed resale refund cannot be recorded. */
    public function recordRefund(HouseAuction $auction, HouseAuctionHold $hold): void
    {
        if ($auction->market === 'resale') {
            $this->notices->recordAccount($auction, $hold->external_account_id, 'refund');
        }
    }
}
