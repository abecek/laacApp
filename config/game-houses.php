<?php

declare(strict_types=1);

return [
    // Page visibility never controls the independent source snapshot schedule.
    'enabled' => env('GAME_HOUSES_ENABLED', true),
    'outbid_mail_enabled' => env('GAME_HOUSES_OUTBID_MAIL_ENABLED', true),
    'account_bids_visible_rows' => env('GAME_HOUSES_ACCOUNT_BIDS_VISIBLE_ROWS', 5),
    'mode' => env('GAME_HOUSES_MODE', 'read'),
    'sales' => [
        'duration_hours' => env('GAME_HOUSES_SALE_DURATION_HOURS', 24),
        'publications_per_hour' => env('GAME_HOUSES_SALE_PUBLICATIONS_PER_HOUR', 1),
        'guild_publications_per_hour' => env('GAME_HOUSES_GUILD_SALE_PUBLICATIONS_PER_HOUR', 1),
        'guild_approval_mail_enabled' => env('GAME_HOUSES_GUILD_SALE_APPROVAL_MAIL_ENABLED', true),
    ],
    'sync_enabled' => env('GAME_HOUSES_SYNC_ENABLED', true),
    'sync_schedule' => env('GAME_HOUSES_SYNC_SCHEDULE', '*/5 * * * *'),
    'maximum_rows' => env('GAME_HOUSES_MAXIMUM_ROWS', 10000),
    'per_page' => env('GAME_HOUSES_PER_PAGE', 25),
    'stale_after_seconds' => env('GAME_HOUSES_STALE_AFTER_SECONDS', 900),
    // Read-mode display only: mirror TFS housePriceEachSQM manually; houses.rent is not the purchase price.
    // Unset/empty means unknown; -1 mirrors disabled native purchases. This never changes TFS or auction terms.
    'native_price_per_sqm' => env('GAME_HOUSES_NATIVE_PRICE_PER_SQM'),
    // An explicit fallback for source town IDs absent from the native towns table; no map/XML import is needed.
    'town_names' => [],
    // Terms are frozen per auction. These settings do not enable unsupported write operations.
    'auctions' => [
        'pricing_path' => env('GAME_HOUSES_AUCTION_PRICING_PATH', resource_path('game-houses/pricing.example.json')),
        'duration_hours' => env('GAME_HOUSES_AUCTION_DURATION_HOURS', 24),
        'minimum_level' => env('GAME_HOUSES_AUCTION_MINIMUM_LEVEL', 8),
        'premium_required' => env('GAME_HOUSES_AUCTION_PREMIUM_REQUIRED', true),
        'bid_increment' => env('GAME_HOUSES_AUCTION_BID_INCREMENT', 100),
        // Zero disables anti-sniping; the total extension cap is separate from a single extension window.
        'anti_sniping_seconds' => env('GAME_HOUSES_AUCTION_ANTI_SNIPING_SECONDS', 0),
        'maximum_extension_seconds' => env('GAME_HOUSES_AUCTION_MAXIMUM_EXTENSION_SECONDS', 3600),
        'maximum_per_character' => env('GAME_HOUSES_MAXIMUM_PER_CHARACTER', 1),
        'maximum_per_account' => env('GAME_HOUSES_MAXIMUM_PER_ACCOUNT', 2),
        'guild_houses_shared_limit' => env('GAME_HOUSES_GUILD_HOUSES_SHARED_LIMIT', true),
        'maximum_guild_per_character' => env('GAME_HOUSES_MAXIMUM_GUILD_PER_CHARACTER', 1),
        'maximum_guild_per_account' => env('GAME_HOUSES_MAXIMUM_GUILD_PER_ACCOUNT', 1),
    ],
];
