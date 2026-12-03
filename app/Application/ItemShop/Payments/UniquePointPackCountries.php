<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class UniquePointPackCountries implements ValidationRule
{
    /**
     * A profile country must resolve to a single regional price.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter") Required by Laravel’s validation contract.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $countries = [];
        foreach ((array) $value as $price) {
            foreach ((array) ($price['countries'] ?? []) as $country) {
                if (in_array($country, $countries, true)) {
                    $fail('Assign each country to only one price in this pack.');

                    return;
                }
                $countries[] = $country;
            }
        }
    }
}
