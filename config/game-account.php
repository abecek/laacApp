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
    'reconstruction' => [
        'enabled' => env('GAME_ACCOUNT_RECONSTRUCTION_ENABLED', false),
        'schedule' => env('GAME_ACCOUNT_RECONSTRUCTION_SCHEDULE', '*/15 * * * *'),
        'lock_seconds' => env('GAME_ACCOUNT_RECONSTRUCTION_LOCK_SECONDS', 900),
        'import_batch_size' => env('GAME_ACCOUNT_RECONSTRUCTION_IMPORT_BATCH_SIZE', 500),
        'send_batch_size' => env('GAME_ACCOUNT_RECONSTRUCTION_SEND_BATCH_SIZE', 50),
        'max_send_attempts' => env('GAME_ACCOUNT_RECONSTRUCTION_MAX_SEND_ATTEMPTS', 3),
        'token_ttl_hours' => env('GAME_ACCOUNT_RECONSTRUCTION_TOKEN_TTL_HOURS', 72),
        'completion_prepared_timeout_seconds' => env(
            'GAME_ACCOUNT_RECONSTRUCTION_COMPLETION_PREPARED_TIMEOUT_SECONDS',
            300,
        ),
    ],
];
