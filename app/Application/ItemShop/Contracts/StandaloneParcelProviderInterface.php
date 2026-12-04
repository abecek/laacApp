<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Contracts;

interface StandaloneParcelProviderInterface
{
    /** Supply the parcel adapter for this profile's game world. */
    public function standaloneParcelTransport(): StandaloneParcelTransportInterface;
}
