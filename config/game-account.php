<?php

declare(strict_types=1);

return [
    'enabled' => env('GAME_ACCOUNT_INTEGRATION_ENABLED', false),
    'block_unverified_login' => env('GAME_ACCOUNT_BLOCK_UNVERIFIED_LOGIN', false),
    'runtime_connection_name' => 'game_runtime',
    'provisioning_prepared_timeout_seconds' => env('GAME_ACCOUNT_PROVISIONING_PREPARED_TIMEOUT_SECONDS', 300),
    'reconciliation' => [
        'enabled' => env('GAME_ACCOUNT_RECONCILIATION_ENABLED', false),
        'schedule' => env('GAME_ACCOUNT_RECONCILIATION_SCHEDULE', '*/10 * * * *'),
        'batch_size' => env('GAME_ACCOUNT_RECONCILIATION_BATCH_SIZE', 100),
    ],
];
