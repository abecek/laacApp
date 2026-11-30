<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'enabled' => env('INTEGRATIONS_GAME_BRIDGE_METRICS_ENABLED', true),
    'schedule' => env('INTEGRATIONS_ADVANCED_BRIDGE_METRICS_SCHEDULE', '* * * * *'),
    'retention_days' => DurationEnvironment::read('INTEGRATIONS_GAME_BRIDGE_METRICS_RETENTION_TIME', 7),
];
