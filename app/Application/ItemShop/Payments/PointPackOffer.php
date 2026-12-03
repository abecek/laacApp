<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

final readonly class PointPackOffer
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public int $points,
        public int $amount,
        public string $currency,
    ) {}
}
