<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use InvalidArgumentException;

final class PointPackCurrencies
{
    public const string DEFAULT = 'pln';

    public const string AMOUNT_PATTERN = '/\A\d{1,5}(?:\.\d{1,2})?\z/';

    /** Common Stripe card currencies that use two decimal places. Amounts are in minor units. */
    private const array MINIMUMS = [
        'aud' => 50,
        'brl' => 50,
        'cad' => 50,
        'chf' => 50,
        'czk' => 1500,
        'dkk' => 250,
        'eur' => 50,
        'gbp' => 30,
        'nok' => 300,
        'pln' => 200,
        'ron' => 200,
        'sek' => 300,
        'usd' => 50,
    ];

    /** @return array<string, string> */
    public static function getOptions(): array
    {
        return array_combine(array_keys(self::MINIMUMS), array_map(strtoupper(...), array_keys(self::MINIMUMS)));
    }

    public static function getMinimumAmount(string $currency): int
    {
        return self::MINIMUMS[$currency] ?? self::MINIMUMS[self::DEFAULT];
    }

    /**
     * Convert a validated decimal form price to minor units without floating point arithmetic.
     *
     * @throws InvalidArgumentException If the input cannot be represented as a price.
     */
    public static function parseAmount(string $value): int
    {
        if (preg_match(self::AMOUNT_PATTERN, $value) !== 1) {
            throw new InvalidArgumentException('Enter a price with up to two decimal places.');
        }

        [$units, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $units * 100 + (int) str_pad($fraction, 2, '0');
    }
}
