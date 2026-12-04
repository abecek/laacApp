<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Data;

/** Source outcome after the driver verifies the delivery identity and contents. */
final readonly class StandaloneParcelReceipt
{
    public function __construct(public string $state, public ?string $resultCode) {}
}
