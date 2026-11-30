<?php

declare(strict_types=1);

return [
    'sync_enabled' => env('GAME_WORLD_ADVANCED_DEATHS_SYNC_ENABLED', true),
    'sync_schedule' => env('GAME_WORLD_ADVANCED_DEATHS_SYNC_SCHEDULE', '*/5 * * * *'),
    'snapshot_limit' => env('GAME_WORLD_ADVANCED_DEATHS_SNAPSHOT_LIMIT', 1000),
    'profile_limit' => env('GAME_WORLD_PUBLIC_CHARACTER_INFO_PROFILE_DEATHS_LIMIT', 8),
];
