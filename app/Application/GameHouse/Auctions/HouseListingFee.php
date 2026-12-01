<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

final readonly class HouseListingFee
{
    /** @var array<string, string> */
    public const array OPERATIONS = [
        'fee_reserve' => 'house.listing_fee.reserve.v1',
        'fee_capture' => 'house.listing_fee.capture.v1',
        'fee_release' => 'house.listing_fee.release.v1',
        'fee_refund' => 'house.listing_fee.refund.v1',
    ];

    public function __construct(
        private Repository $config,
        private HouseConfiguration $houses,
        private GameBridgeConnection $bridge,
    ) {}

    /**
     * Quote only private houses using exact integer gold.
     *
     * @return array{mode: string, rate: int, area: int, amount: int}|null
     *
     * @throws HouseAuctionException If the fee configuration or source area cannot produce a valid quote.
     */
    public function quote(GameHouse $house): ?array
    {
        if ($house->guild_external_id !== null || ($house->source_type ?? $house->local_type) === 'guild_house') {
            return null;
        }
        $enabled = filter_var(
            $this->config->get('game-houses.sales.listing_fee_enabled', false),
            FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE,
        );
        if ($enabled === false) {
            return null;
        }
        $mode = $this->config->get('game-houses.sales.listing_fee_mode');
        if ($enabled !== true || ! in_array($mode, ['fixed', 'per_sqm'], true)) {
            throw new HouseAuctionException('The house listing fee is misconfigured. Contact support.');
        }
        $rate = $this->configuredRate();
        if ($mode === 'fixed') {
            return ['mode' => $mode, 'rate' => $rate, 'area' => 0, 'amount' => $rate];
        }
        $area = $house->size;
        if ($area < 1 || $rate > intdiv(PHP_INT_MAX, $area)) {
            throw new HouseAuctionException('A house listing fee cannot be calculated for this house.');
        }

        return ['mode' => $mode, 'rate' => $rate, 'area' => $area, 'amount' => $rate * $area];
    }

    /**
     * Return a terminal private rejection only to the original seller on the same house page.
     *
     * @throws QueryException If the seller’s latest listing outcome cannot be read.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function latestFailure(GameHouse $house, ?HouseAuction $active, ?User $user): ?string
    {
        if ($active !== null || $user === null) {
            return null;
        }
        $listing = HouseAuction::query()->where('house_id', $house->id)
            ->where('seller_user_id', $user->id)->latest('id')->first();

        return $listing?->listing_fee !== null && $listing->published_at === null && $listing->state === 'cancelled'
            ? HouseAuctionLabels::listingFeeFailure($listing->result_code) : null;
    }

    /** @throws HouseAuctionException If the configured rate is invalid. */
    private function configuredRate(): int
    {
        try {
            return $this->houses->getIntegerConfigValue('sales.listing_fee_gold', PHP_INT_MAX);
        } catch (InvalidArgumentException $exception) {
            throw new HouseAuctionException(
                'The house listing fee is misconfigured. Contact support.',
                previous: $exception,
            );
        }
    }

    /**
     * Confirm the game can reserve, capture and return funds before storing a new financial intent.
     *
     * @throws GameBridgeException|GameDriverOperationException If a required source handler is unavailable.
     */
    public function requireOperations(): void
    {
        if (array_diff(self::OPERATIONS, $this->bridge->capabilities()) !== []) {
            throw new GameBridgeException('The game server cannot process house listing fees right now.');
        }
    }
}
