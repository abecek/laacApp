<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Propagated exception imports add no runtime dependencies. */
final readonly class CancelHouseAuction
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private HouseConfiguration $configuration,
        private DatabaseManager $database,
        private RecordHouseSaleNotice $notices,
    ) {}

    /**
     * Stop future bidding, not an unconfirmed source operation. Held money remains tracked until refund receipt.
     *
     * @throws AuthorizationException If the active administrator lacks the auction-management permission.
     * @throws HouseAuctionException If reason, auction state or an unresolved command prevents cancellation.
     * @throws ModelNotFoundException If the auction is missing or belongs to another driver scope.
     * @throws QueryException If locked auction state or its audit entry cannot be read or persisted.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws PDOException If the cancellation transaction cannot begin, commit or roll back.
     * @throws Throwable If model or transaction lifecycle extensions propagate another failure.
     */
    public function cancel(int $id, string $reason): void
    {
        if (trim($reason) === '' || mb_strlen($reason) > 1000) {
            throw new HouseAuctionException('Provide a cancellation reason between 1 and 1000 characters.');
        }
        $this->database->connection('app')->transaction(function () use ($id, $reason): void {
            $houseIds = GameHouse::query()
                ->where($this->configuration->getScope())
                ->select('id');
            $auction = HouseAuction::query()
                ->whereIn('house_id', $houseIds)
                ->lockForUpdate()
                ->findOrFail($id);
            $permission = $auction->market === 'resale' ? AdminPermissionKey::GameHouseSalesManage
                : AdminPermissionKey::GameHouseAuctionsManage;
            if (! $this->permissions->currentCan($permission)) {
                throw new AuthorizationException;
            }
            if (! in_array($auction->state, ['awaiting_bid', 'open', 'awaiting_approval'], true)
                || $auction->pending_command_id !== null) {
                throw new HouseAuctionException('Resolve the pending game operation before cancelling this auction.');
            }
            $auction->update(['state' => 'refunding', 'result_code' => 'administrative']);
            $this->notices->cancel($auction);
            HouseAuctionAction::query()->create([
                'auction_id' => $auction->id,
                'kind' => 'cancel',
                'state' => 'applied',
                'admin_id' => $this->permissions->currentAdminUser()?->id,
                'reason' => trim($reason),
            ]);
        }, 3);
    }
}
