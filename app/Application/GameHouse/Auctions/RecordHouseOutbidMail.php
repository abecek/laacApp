<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameHouse\HouseConfiguration;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\GameHouse\HouseOutbidMail;
use App\Models\User;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class RecordHouseOutbidMail
{
    public function __construct(private HouseConfiguration $configuration) {}

    /**
     * Called in the source-confirmation transaction, never for an unconfirmed higher bid or self-increase.
     *
     * @throws QueryException If original recipient lookup or the durable mail intent cannot be stored.
     * @throws Throwable If model lifecycle extensions fail within the owning confirmation transaction.
     */
    public function record(HouseAuction $auction, HouseAuctionHold $old, int $higherAmount): void
    {
        if (! $this->configuration->isOutbidMailEnabled()) {
            return;
        }
        $user = User::query()->find($old->user_id);
        if ($user === null || $user->status === PublicUserStatus::Deleted || $user->email_verified_at === null) {
            return;
        }
        $scope = $auction->house->only(['server_key', 'driver_key', 'driver_profile']);
        $links = $user->gameAccountLinks()
            ->where($scope)
            ->where('external_account_id', $old->external_account_id)
            ->where('status', GameAccountLinkStatus::Active)
            ->limit(2)
            ->get();
        if ($links->count() !== 1) {
            return;
        }
        HouseOutbidMail::query()->firstOrCreate(['hold_id' => $old->id], [
            'user_id' => $user->id,
            'link_id' => $links->first()->id,
            'recipient_email' => $user->email,
            'house_name' => $auction->house->name,
            'character_name' => $old->character->name ?? 'Unavailable',
            'bid_amount' => $old->amount,
            'higher_amount' => $higherAmount,
        ]);
    }
}
