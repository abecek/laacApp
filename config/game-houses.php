<?php

declare(strict_types=1);

return [
    // Page visibility never controls the independent source snapshot schedule.
    'enabled' => env('GAME_HOUSES_ENABLED', true),
    'mode' => env('GAME_HOUSES_MODE', 'read'),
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
];
