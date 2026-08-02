<?php

declare(strict_types=1);

return [
    'enabled' => env('PUBLIC_TWO_FACTOR_ENABLED', true),
    'required' => env('PUBLIC_TWO_FACTOR_REQUIRED', false),
    'issuer' => env('PUBLIC_TWO_FACTOR_ISSUER', env('APP_NAME', 'LAAC Account Maker')),
    'recovery_code_count' => (int) env('PUBLIC_TWO_FACTOR_RECOVERY_CODE_COUNT', 10),
    'code_window' => (int) env('PUBLIC_TWO_FACTOR_CODE_WINDOW', 1),
    'challenge_ttl_minutes' => (int) env('PUBLIC_TWO_FACTOR_CHALLENGE_TTL_MINUTES', 5),
    'challenge_attempts' => (int) env('PUBLIC_TWO_FACTOR_CHALLENGE_ATTEMPTS', 5),
    'reset_attempts' => (int) env('PUBLIC_TWO_FACTOR_RESET_ATTEMPTS', 5),
    'reset_decay_seconds' => (int) env('PUBLIC_TWO_FACTOR_RESET_DECAY_SECONDS', 3600),
    'reset_delay_minutes' => (int) env('PUBLIC_TWO_FACTOR_RESET_DELAY_MINUTES', 15),
    'reset_schedule' => env('PUBLIC_TWO_FACTOR_RESET_SCHEDULE', '* * * * *'),
    'reset_batch_size' => (int) env('PUBLIC_TWO_FACTOR_RESET_BATCH_SIZE', 100),
];
