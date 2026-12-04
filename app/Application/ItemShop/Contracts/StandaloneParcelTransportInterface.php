<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Contracts;

use App\Application\ItemShop\Data\StandaloneParcelReceipt;
use App\Application\ItemShop\Data\StandaloneParcelRequest;

interface StandaloneParcelTransportInterface
{
    /** A recent consumer heartbeat is required for new purchases. */
    public function hasHeartbeat(string $server): bool;

    /** Can one parcel contain this many units of one item type? */
    public function supportsUnits(int $units): bool;

    /** Can this profile address the selected depot? */
    public function supportsTown(int $townId): bool;

    /**
     * Submit once under the original delivery ID or read the matching receipt.
     * An already submitted order must never be recreated if its source record disappears.
     *
     * @return StandaloneParcelReceipt|null Missing or conflicting receipts require review.
     */
    public function exchange(StandaloneParcelRequest $request, bool $submitted): ?StandaloneParcelReceipt;
}
