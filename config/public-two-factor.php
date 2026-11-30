<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'enabled' => env('PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED', true),
    'required' => env('PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_REQUIRED', false),
    'issuer' => env('PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ISSUER', env('APP_NAME', 'LAAC Account Maker')),
    'recovery_code_count' => (int) env('PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RECOVERY_CODE_COUNT', 10),
    'code_window' => (int) env('PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_TOTP_STEP_TOLERANCE', 1),
    'challenge_ttl_minutes' => (int) DurationEnvironment::read(
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_CHALLENGE_TTL_TIME',
        5,
    ),
    'challenge_attempts' => (int) env('PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_CHALLENGE_ATTEMPTS', 5),
    'reset_attempts' => (int) env('PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_REQUEST_LIMIT', 5),
    'reset_decay_seconds' => (int) DurationEnvironment::read(
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_REQUEST_WINDOW_TIME',
        3600,
    ),
    'reset_delay_minutes' => (int) DurationEnvironment::read(
        'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_RESET_DELAY_TIME',
        15,
    ),
    'reset_schedule' => env('PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_SCHEDULE', '* * * * *'),
    'reset_batch_size' => (int) env('PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_BATCH_SIZE', 100),
];
