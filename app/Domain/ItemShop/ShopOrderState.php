<?php

declare(strict_types=1);

namespace App\Domain\ItemShop;

enum ShopOrderState: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Retryable = 'retryable';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting delivery',
            self::Delivered => 'Delivered',
            self::Retryable => 'Delivery requires attention',
            self::Failed => 'Delivery declined',
        };
    }
}
