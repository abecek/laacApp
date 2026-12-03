<?php

declare(strict_types=1);

namespace App\Application\ItemShop\ViewModels;

final class PointPaymentPrice
{
    /** Show the exact amount in the viewer's locale, with the three-letter payment currency. */
    public static function format(int $amount, string $currency = 'pln'): string
    {
        $localized = in_array(app()->getLocale(), ['pl', 'br'], true);
        $value = number_format($amount / 100, 2, $localized ? ',' : '.', $localized ? "\u{00a0}" : ',');

        return $value.' '.strtoupper($currency);
    }
}
