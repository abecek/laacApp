<?php

declare(strict_types=1);

namespace App\Console\Commands\ItemShop;

use App\Application\ItemShop\DispatchShopOrders;
use App\Application\ItemShop\SendShopOrderMail;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository;

final class ProcessShopOrdersCommand extends Command
{
    protected $signature = 'shop:process-orders';

    protected $description = 'Queue pending Item Shop deliveries and send confirmed order email';

    public function handle(DispatchShopOrders $orders, SendShopOrderMail $mail, Repository $cache): int
    {
        $orders->run();
        $mail->run();
        $cache->forever('item-shop.processor.last-run', now()->toIso8601String());

        return self::SUCCESS;
    }
}
