<?php

declare(strict_types=1);

return [
    ['Item Shop', 'Catalog', [
        'ITEM_SHOP_CATALOG_ENABLED' => [
            'item-shop.enabled', 'Item Shop', 'Allow eligible players to buy offers with their LAAC points.',
            false, 'type' => 'boolean',
        ],
        'ITEM_SHOP_CATALOG_GUEST_VISIBILITY' => [
            'item-shop.guest_catalog', 'Public catalog', 'Let guests browse offers and prices before signing in.',
            false, 'type' => 'boolean', 'dependsOn' => 'ITEM_SHOP_CATALOG_ENABLED',
        ],
        'ITEM_SHOP_CATALOG_CURRENCY_NAME' => [
            'item-shop.currency_name', 'Point currency name', 'Label displayed beside balances and prices.', null,
        ],
    ]],
    ['Item Shop', 'Delivery', [
        'ITEM_SHOP_DELIVERY_TOWN_ID' => [
            'item-shop.town_id', 'Delivery town ID', 'Game-world town for deliveries to a city depot.',
            null, 'type' => 'integer', 'minimum' => 1, 'maximum' => 2147483647,
        ],
        'ITEM_SHOP_DELIVERY_SCHEDULE' => [
            'item-shop.schedule', 'Order processing schedule', 'Five-part cron expression for dispatching orders.',
            '* * * * *', 'type' => 'cron',
        ],
    ]],
];
