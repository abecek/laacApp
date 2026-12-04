<?php

declare(strict_types=1);

$webhookPattern = '/\Awhsec_[A-Za-z0-9_-]+\z/';
$webhookFormatMessage = 'Enter only the Stripe webhook signing secret starting with whsec_.';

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
    ['Item Shop', 'Payments', [
        'ITEM_SHOP_PAYMENTS_STRIPE_ENABLED' => [
            'item-shop.payments.stripe.enabled', 'Point purchases', 'Allow verified accounts to buy point packs with Stripe.',
            false, 'type' => 'boolean', 'dependsOn' => 'ITEM_SHOP_CATALOG_ENABLED',
        ],
        'ITEM_SHOP_PAYMENTS_STRIPE_COUNTRIES' => [
            'item-shop.payments.stripe.countries', 'Allowed countries',
            'Use the buyer’s profile country for new payments. Leave empty to allow all countries.',
            [], 'type' => 'list', 'maximum' => 250, 'optionsSource' => 'countries', 'multiSelect' => true,
            'allowEmptySelection' => true, 'dependsOn' => 'ITEM_SHOP_PAYMENTS_STRIPE_ENABLED',
        ],
        'ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_WALLET' => [
            'item-shop.payments.stripe.sandbox_wallet', 'Credit points in Sandbox',
            'Add spendable points after a confirmed test payment. The choice applies to new Checkout sessions.',
            false, 'type' => 'boolean', 'dependsOn' => 'ITEM_SHOP_PAYMENTS_STRIPE_ENABLED',
            'permission' => 'settings.deployment',
            'impact' => 'Use a dedicated test database. Enabling this disables new Live Stripe checkout sessions.',
        ],
        'ITEM_SHOP_PAYMENTS_STRIPE_MODE' => [
            'item-shop.payments.stripe.mode', 'Stripe mode',
            'Select which set of Stripe keys to use for new payments. Use Sandbox for test payments.',
            'sandbox', 'type' => 'choice', 'choices' => ['sandbox', 'live'],
            'choiceLabels' => ['sandbox' => 'Sandbox', 'live' => 'Live'],
            'impact' => 'Switching to Live can collect real money on new purchases.',
        ],
        'ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_API_KEY' => [
            'item-shop.payments.stripe.sandbox_key', 'Sandbox Secret key',
            'In your Stripe Sandbox, open API keys and copy the Secret key (sk_test_) or a restricted key (rk_test_). '
                .'Hosted Stripe Checkout does not use the Publishable key (pk_test_).',
            '', 'type' => 'secret', 'requiresSecrets' => true,
            'secretPattern' => '/\A(?:sk|rk)_test_[A-Za-z0-9_-]+\z/',
            'secretFormatMessage' => 'Enter a Stripe Sandbox secret key starting with sk_test_ or rk_test_.',
        ],
        'ITEM_SHOP_PAYMENTS_STRIPE_SANDBOX_WEBHOOK_SECRET' => [
            'item-shop.payments.stripe.sandbox_webhook_secret', 'Sandbox webhook signing secret',
            'Copy the Signing secret (whsec_) from the sandbox webhook destination in Stripe Workbench. '
                .'For local testing, use the whsec_ value printed by stripe listen.', '',
            'type' => 'secret', 'requiresSecrets' => true,
            'secretPattern' => $webhookPattern, 'secretFormatMessage' => $webhookFormatMessage,
        ],
        'ITEM_SHOP_PAYMENTS_STRIPE_LIVE_API_KEY' => [
            'item-shop.payments.stripe.live_key', 'Live Secret key',
            'In Stripe Live, open API keys and copy the Secret key (sk_live_) or a restricted key (rk_live_). '
                .'Hosted Stripe Checkout does not use the Publishable key (pk_live_).',
            '', 'type' => 'secret', 'requiresSecrets' => true,
            'secretPattern' => '/\A(?:sk|rk)_live_[A-Za-z0-9_-]+\z/',
            'secretFormatMessage' => 'Enter a Stripe Live secret key starting with sk_live_ or rk_live_.',
            'impact' => 'Changing the Stripe account can prevent reconciliation of existing payments.',
        ],
        'ITEM_SHOP_PAYMENTS_STRIPE_LIVE_WEBHOOK_SECRET' => [
            'item-shop.payments.stripe.live_webhook_secret', 'Live webhook signing secret',
            'Copy the Signing secret (whsec_) from the live webhook destination in Stripe Workbench. '
                .'Use the secret for the endpoint ending in /api/stripe/point-payments/live.', '',
            'type' => 'secret', 'requiresSecrets' => true,
            'secretPattern' => $webhookPattern, 'secretFormatMessage' => $webhookFormatMessage,
        ],
        'ITEM_SHOP_PAYMENTS_STRIPE_RECONCILIATION_SCHEDULE' => [
            'item-shop.payments.stripe.reconciliation_schedule', 'Stripe reconciliation schedule',
            'Five-part cron expression for retrying pending Stripe events and checking incomplete payments.',
            '* * * * *', 'type' => 'cron',
        ],
    ], ['subgroup' => 'Stripe']],
    ['Item Shop', 'Delivery', [
        'ITEM_SHOP_DELIVERY_BACKEND' => [
            'item-shop.delivery_backend', 'Delivery backend',
            'Select the handler for new purchases. The standalone GlobalEvent delivers single-item parcels on '
                .'compatible game profiles. Accepted orders keep their original handler.',
            'bridge', 'type' => 'choice',
            'choices' => ['bridge', 'globalevent'],
            'choiceLabels' => ['bridge' => 'Game Bridge', 'globalevent' => 'Standalone parcel GlobalEvent'],
            'impact' => 'The selected handler determines which products can be purchased and delivered.',
        ],
        'ITEM_SHOP_DELIVERY_USE_CHARACTER_TOWN' => [
            'item-shop.use_character_town', 'Use the recipient’s home town',
            'Deliver items and bundles to the depot in the selected character’s home town.',
            false, 'type' => 'boolean',
        ],
        'ITEM_SHOP_DELIVERY_DEFAULT_TOWN_ID' => [
            'item-shop.default_town_id', 'Default delivery town ID',
            'Required when Item Shop is enabled. Used for fixed delivery and for characters in excluded towns.',
            null, 'type' => 'nullable_integer', 'minimum' => 1, 'maximum' => 2147483647,
        ],
        'ITEM_SHOP_DELIVERY_EXCLUDED_TOWN_IDS' => [
            'item-shop.excluded_town_ids', 'Excluded town IDs',
            'Comma-separated town IDs, for example 1, 7. Items for characters in these towns go to the default depot.',
            '', 'type' => 'integer_list', 'minimum' => 1, 'maximum' => 2147483647,
        ],
        'ITEM_SHOP_DELIVERY_MINIMUM_CHARACTER_LEVEL' => [
            'item-shop.minimum_character_level', 'Minimum character level',
            'The recipient must reach this level to buy items and bundles.',
            1, 'type' => 'integer', 'minimum' => 1, 'maximum' => 2147483647,
        ],
        'ITEM_SHOP_DELIVERY_SCHEDULE' => [
            'item-shop.schedule', 'Order processing schedule', 'Five-part cron expression for dispatching orders.',
            '* * * * *', 'type' => 'cron',
        ],
    ]],
];
