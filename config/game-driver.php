<?php

declare(strict_types=1);

return [
    'driver' => env('GAME_DRIVER', 'null'),
    'profile' => env('GAME_DRIVER_PROFILE', 'auto'),
    'server_key' => env('GAME_SERVER_KEY', 'primary'),

    'sync' => [
        'batch_size' => env('GAME_SYNC_BATCH_SIZE', 500),
        'lock_seconds' => env('GAME_SYNC_LOCK_SECONDS', 3600),
        'characters' => [
            'bulk' => [
                'enabled' => env('GAME_CHARACTER_BULK_SYNC_ENABLED', false),
                'schedule' => env('GAME_CHARACTER_BULK_SYNC_SCHEDULE', '0 * * * *'),
            ],
            'delta' => [
                'enabled' => env('GAME_CHARACTER_DELTA_SYNC_ENABLED', false),
                'schedule' => env('GAME_CHARACTER_DELTA_SYNC_SCHEDULE', '*/5 * * * *'),
            ],
        ],
        'online' => [
            'enabled' => env('GAME_ONLINE_SYNC_ENABLED', false),
            'schedule' => env('GAME_ONLINE_SYNC_SCHEDULE', '* * * * *'),
        ],
    ],
];
