<?php

declare(strict_types=1);

return [
    'enabled' => env('GAME_BRIDGE_METRICS_HISTORY_ENABLED', true),
    'schedule' => env('GAME_BRIDGE_METRICS_HISTORY_SCHEDULE', '* * * * *'),
    'retention_days' => env('GAME_BRIDGE_METRICS_HISTORY_RETENTION_DAYS', 7),
];
