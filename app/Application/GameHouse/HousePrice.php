<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Models\GameHouse\GameHouse;
use InvalidArgumentException;

final readonly class HousePrice
{
    public function __construct(private HouseConfiguration $configuration) {}

    /**
     * A read-mode reference price is neither a resale offer nor a frozen LAAC auction term.
     *
     * @throws InvalidArgumentException If the configured mode or manually mirrored native price is invalid.
     */
    public function amount(GameHouse $house): ?int
    {
        if ($this->configuration->mode() !== 'read') {
            return null;
        }
        $rate = $this->configuration->nativePricePerSqm();
        if ($rate === null || $house->size <= 0 || ($rate > 0 && $house->size > intdiv(PHP_INT_MAX, $rate))) {
            return null;
        }

        return $house->size * $rate;
    }

    /** Keep missing/invalid/overflowed prices distinct from an explicitly configured free native purchase. */
    public function label(GameHouse $house): string
    {
        try {
            $amount = $this->amount($house);
        } catch (InvalidArgumentException) {
            return __('Unavailable');
        }
        if ($amount === null) {
            return __('Unavailable');
        }

        // Group decimal digits directly: converting a large integer to float can round away gold units.
        return preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $amount).' '.__('gold');
    }
}
