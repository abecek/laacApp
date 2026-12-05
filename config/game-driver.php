<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'driver' => env('GAME_DRIVER', 'null'),
    'profile' => env('GAME_DRIVER_PROFILE', 'auto'),
    'legacy_guild_halls' => env('TFS_LEGACY_GUILD_HALLS', false),
    'legacy_world_id' => env('TFS_LEGACY_WORLD_ID', 0),
    'server_key' => env('GAME_SERVER_KEY', 'primary'),

    'sync' => [
        'batch_size' => env('GAME_WORLD_ADVANCED_SYNC_BATCH_SIZE', 500),
        'lock_seconds' => DurationEnvironment::read('GAME_SYNC_LOCK_TIME', 3600),
        'characters' => [
            'bulk' => [
                'enabled' => env('GAME_WORLD_ADVANCED_CHARACTER_FULL_SYNC_ENABLED', false),
                'schedule' => env('GAME_WORLD_ADVANCED_CHARACTER_FULL_SYNC_SCHEDULE', '0 * * * *'),
            ],
            'delta' => [
                'enabled' => env('GAME_WORLD_ADVANCED_CHARACTER_DELTA_SYNC_ENABLED', false),
                'schedule' => env('GAME_WORLD_ADVANCED_CHARACTER_DELTA_SYNC_SCHEDULE', '*/5 * * * *'),
            ],
        ],
        'online' => [
            'enabled' => env('GAME_WORLD_ADVANCED_ONLINE_SYNC_ENABLED', false),
            'schedule' => env('GAME_WORLD_ADVANCED_ONLINE_SYNC_SCHEDULE', '* * * * *'),
        ],
    ],
];
