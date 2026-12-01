<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    // Page visibility never controls the independent source snapshot schedule.
    'enabled' => env('HOUSES_CATALOG_PUBLIC_ENABLED', true),
    'outbid_mail_enabled' => env('HOUSES_AUCTIONS_SALES_OUTBID_MAIL_ENABLED', true),
    'account_bids_visible_rows' => env('HOUSES_AUCTIONS_SALES_VISIBLE_ACCOUNT_BID_ROWS', 5),
    'mode' => env('HOUSES_CATALOG_MODE', 'read'),
    'rent' => [
        'enabled' => env('HOUSES_RENT_ENABLED', false),
        'interval' => DurationEnvironment::read('HOUSES_RENT_BILLING_INTERVAL_TIME', '30d'),
        'retry' => DurationEnvironment::read('HOUSES_RENT_RETRY_INTERVAL_TIME', '1d'),
        'grace' => DurationEnvironment::read('HOUSES_RENT_GRACE_PERIOD_TIME', '7d'),
        'maximum_attempts' => env('HOUSES_RENT_MAX_COLLECTION_ATTEMPTS', 3),
        'maximum_warnings' => env('HOUSES_RENT_MAX_GAME_WARNINGS', 3),
        'mail_enabled' => env('HOUSES_RENT_NOTICE_MAIL_ENABLED', true),
        'premium_required' => env('HOUSES_RENT_OWNERSHIP_PREMIUM_REQUIRED', false),
        'premium_reminder_interval' => DurationEnvironment::read('HOUSES_RENT_PREMIUM_REMINDER_INTERVAL_TIME', '1d'),
        'premium_grace' => DurationEnvironment::read('HOUSES_RENT_PREMIUM_GRACE_PERIOD_TIME', '7d'),
        'ban_grace' => DurationEnvironment::read('HOUSES_RENT_PERMANENT_BAN_GRACE_PERIOD_TIME', '30d'),
    ],
    'sales' => [
        'listing_fee_enabled' => env('HOUSES_AUCTIONS_SALES_LISTING_FEE_ENABLED', false),
        'listing_fee_mode' => env('HOUSES_AUCTIONS_SALES_LISTING_FEE_MODE', 'fixed'),
        'listing_fee_gold' => env('HOUSES_AUCTIONS_SALES_LISTING_FEE_GOLD', 1000),
        'duration_hours' => DurationEnvironment::read('HOUSES_AUCTIONS_SALES_RESALE_DURATION_TIME', 24),
        'publications_per_hour' => env('HOUSES_ADVANCED_PERSONAL_SALES_PER_HOUR', 1),
        'guild_publications_per_hour' => env('HOUSES_ADVANCED_GUILD_SALES_PER_HOUR', 1),
        'guild_approval_mail_enabled' => env('HOUSES_AUCTIONS_SALES_GUILD_SALE_APPROVAL_MAIL_ENABLED', true),
    ],
    'sync_enabled' => env('HOUSES_ADVANCED_HOUSE_SYNC_ENABLED', true),
    'sync_schedule' => env('HOUSES_ADVANCED_HOUSE_SYNC_SCHEDULE', '*/5 * * * *'),
    'maximum_rows' => env('HOUSES_ADVANCED_MAXIMUM_ROWS', 10000),
    'per_page' => env('HOUSES_CATALOG_PER_PAGE', 25),
    'stale_after_seconds' => DurationEnvironment::read('HOUSES_ADVANCED_HOUSE_SNAPSHOT_MAX_AGE_TIME', 900),
    // Read-mode display only: mirror TFS housePriceEachSQM manually; houses.rent is not the purchase price.
    // Unset/empty means unknown; -1 mirrors disabled native purchases. This never changes TFS or auction terms.
    'native_price_per_sqm' => env('HOUSES_CATALOG_NATIVE_PRICE_PER_SQM'),
    // An explicit fallback for source town IDs absent from the native towns table; no map/XML import is needed.
    'town_names' => [],
    // Terms are frozen per auction. These settings do not enable unsupported write operations.
    'auctions' => [
        'pricing_path' => env('GAME_HOUSES_AUCTION_PRICING_PATH', resource_path('game-houses/pricing.example.json')),
        'duration_hours' => DurationEnvironment::read('HOUSES_AUCTIONS_SALES_PRIMARY_AUCTION_DURATION_TIME', 24),
        'minimum_level' => env('HOUSES_AUCTIONS_SALES_BIDDER_MIN_LEVEL', 8),
        'premium_required' => env('HOUSES_AUCTIONS_SALES_PRIMARY_BID_PREMIUM_REQUIRED', true),
        'bid_increment' => env('HOUSES_AUCTIONS_SALES_MIN_BID_INCREMENT', 100),
        // Zero disables anti-sniping; the total extension cap is separate from a single extension window.
        'anti_sniping_seconds' => DurationEnvironment::read('HOUSES_AUCTIONS_SALES_LATE_BID_EXTENSION_WINDOW_TIME', 0),
        'maximum_extension_seconds' => DurationEnvironment::read(
            'HOUSES_AUCTIONS_SALES_LATE_BID_EXTENSION_CAP_TIME',
            3600,
        ),
        'maximum_per_character' => env('HOUSES_AUCTIONS_SALES_MAX_HOUSES_PER_CHARACTER', 1),
        'maximum_per_account' => env('HOUSES_AUCTIONS_SALES_MAX_HOUSES_PER_ACCOUNT', 2),
        'guild_houses_shared_limit' => env('HOUSES_AUCTIONS_SALES_SHARE_GUILD_PERSONAL_LIMITS', true),
        'maximum_guild_per_character' => env('HOUSES_AUCTIONS_SALES_MAX_GUILD_HOUSES_PER_CHARACTER', 1),
        'maximum_guild_per_account' => env('HOUSES_AUCTIONS_SALES_MAX_GUILD_HOUSES_PER_ACCOUNT', 1),
    ],
];
