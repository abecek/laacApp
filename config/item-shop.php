<?php

declare(strict_types=1);

return [
    'enabled' => false,
    'guest_catalog' => false,
    'currency_name' => null,
    'default_town_id' => null,
    'excluded_town_ids' => '',
    'minimum_character_level' => 1,
    'use_character_town' => false,
    'delivery_backend' => env('ITEM_SHOP_DELIVERY_BACKEND', 'bridge'),
    'schedule' => '* * * * *',
    'payments' => [
        'stripe' => [
            'enabled' => env('ITEM_SHOP_PAYMENTS_STRIPE_ENABLED', false),
            'countries' => [],
            'mode' => env('ITEM_SHOP_PAYMENTS_STRIPE_MODE', 'sandbox'),
            'reconciliation_schedule' => env('ITEM_SHOP_PAYMENTS_STRIPE_RECONCILIATION_SCHEDULE', '* * * * *'),
            'sandbox_key' => env('ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_API_KEY', ''),
            'sandbox_webhook_secret' => env('ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_WEBHOOK_SECRET', ''),
            'live_key' => env('ITEM_SHOP_PAYMENTS_STRIPE_LIVE_API_KEY', ''),
            'live_webhook_secret' => env('ITEM_SHOP_PAYMENTS_STRIPE_LIVE_WEBHOOK_SECRET', ''),
            'sandbox_wallet' => env('ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_WALLET', false),
        ],
    ],
];
