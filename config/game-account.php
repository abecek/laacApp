<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'enabled' => env('GAME_ACCOUNT_INTEGRATION_ENABLED', false),
    'block_unverified_login' => env('GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN', false),
    'runtime_connection_name' => 'game_runtime',
    'provisioning_prepared_timeout_seconds' => DurationEnvironment::read('GAME_ACCOUNT_PROVISIONING_PREPARED_TIMEOUT_TIME', 300),
    'reconciliation' => [
        'enabled' => env('GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECONCILIATION_ENABLED', false),
        'schedule' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONCILIATION_SCHEDULE', '*/10 * * * *'),
        'batch_size' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONCILIATION_BATCH_SIZE', 100),
    ],
    'reconstruction' => [
        'enabled' => env('GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_DELIVERY_ENABLED', false),
        'schedule' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_DELIVERY_SCHEDULE', '*/15 * * * *'),
        'lock_seconds' => DurationEnvironment::read('GAME_ACCOUNT_RECONSTRUCTION_LOCK_TIME', 900),
        'import_batch_size' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONSTRUCTION_IMPORT_BATCH_SIZE', 500),
        'send_batch_size' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_DELIVERY_BATCH_SIZE', 50),
        'max_send_attempts' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_MAX_SEND_ATTEMPTS', 3),
        'token_ttl_hours' => DurationEnvironment::read('GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_TTL_TIME', 72),
        'completion_prepared_timeout_seconds' => DurationEnvironment::read(
            'GAME_ACCOUNT_RECONSTRUCTION_COMPLETION_PREPARED_TIMEOUT_TIME',
            300,
        ),
    ],
];
