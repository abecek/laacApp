<?php

declare(strict_types=1);

return [
    'sync_enabled' => env('GAME_DEATHS_SYNC_ENABLED', true),
    'sync_schedule' => env('GAME_DEATHS_SYNC_SCHEDULE', '*/5 * * * *'),
    'snapshot_limit' => env('GAME_DEATHS_SNAPSHOT_LIMIT', 1000),
    'profile_limit' => env('GAME_DEATHS_PROFILE_LIMIT', 8),
];
