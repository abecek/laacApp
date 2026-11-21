<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameHouse\Auctions\ReadHouseAuctionPricing;
use App\Models\GameHouse\GameHouse;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final readonly class HousePrice
{
    public function __construct(
        private HouseConfiguration $configuration,
        private ReadHouseAuctionPricing $pricing,
    ) {}

    /**
     * A read-mode reference price is neither a resale offer nor a frozen LAAC auction term.
     *
     * @throws InvalidArgumentException If the configured mode or manually mirrored native price is invalid.
     */
    public function getAmount(GameHouse $house): ?int
    {
        $rate = $this->configuration->getMode() === 'read' ? $this->configuration->getNativePricePerSqm()
            : $this->pricing->getRate((string) $house->town_id);
        if ($rate === null || $house->size <= 0 || ($rate > 0 && $house->size > intdiv(PHP_INT_MAX, $rate))) {
            return null;
        }

        return $house->size * $rate;
    }

    /** Keep missing/invalid/overflowed prices distinct from an explicitly configured free native purchase. */
    public function getLabel(GameHouse $house): string
    {
        try {
            $amount = $this->getAmount($house);
        } catch (InvalidArgumentException) {
            return __('Unavailable');
        }
        if ($amount === null) {
            return __('Unavailable');
        }

        // Group decimal digits directly: converting a large integer to float can round away gold units.
        return preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $amount).' '.__('gold');
    }

    /**
     * Sort the displayed price before pagination, including write-mode town overrides; nulls remain last.
     *
     * @param  Builder<GameHouse>  $query
     */
    public function sort(Builder $query, string $direction): void
    {
        try {
            $pricing = $this->configuration->getMode() === 'read' ?
                ['default' => $this->configuration->getNativePricePerSqm(), 'towns' => []] : $this->pricing->getRates();
        } catch (InvalidArgumentException) {
            return;
        }
        if ($pricing['default'] === null) {
            return;
        }
        $cases = [];
        $bindings = [];
        foreach ($pricing['towns'] as $town => $rate) {
            $cases[] = 'WHEN ? THEN ?';
            array_push($bindings, (string) $town, $rate);
        }
        $rate = $cases === [] ? '?' : 'CASE town_id '.implode(' ', $cases).' ELSE ? END';
        $bindings[] = $pricing['default'];
        // DECIMAL avoids overflowing MariaDB's signed BIGINT before the explicit signed-int64 range guard.
        $amount = 'CAST(size AS DECIMAL(40,0)) * ('.$rate.')';
        $expression = 'CASE WHEN size > 0 AND ('.$amount.') <= '.PHP_INT_MAX.' THEN '.$amount.' ELSE NULL END';
        $bindings = [...$bindings, ...$bindings];
        $query->orderByRaw('('.$expression.') IS NULL', $bindings)
            ->orderByRaw($expression.' '.($direction === 'desc' ? 'desc' : 'asc'), $bindings);
    }
}
