<?php

declare(strict_types=1);

namespace App\Application\ItemShop\ViewModels;

use App\Domain\ItemShop\ShopOrderState;
use App\Models\ItemShop\ShopOrder;

final class ShopOrderStatus
{
    /** Return the public message for a known, finalized delivery refusal. */
    public static function getDeclineMessage(ShopOrder $order): ?string
    {
        if ($order->state === ShopOrderState::Failed && $order->result_code === 'outfit_required') {
            return 'The selected character needs the base outfit. Your reserved points are available again.';
        }

        return null;
    }
}
