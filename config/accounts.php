<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Public Account Login History
    |--------------------------------------------------------------------------
    |
    | Public login history is optional because communities may choose different
    | privacy and storage policies. Future login-recording code should keep only
    | the newest events per user according to this limit.
    |
    */

    'public_login_history' => [
        'enabled' => env('ACCOUNTS_PUBLIC_LOGIN_HISTORY_ENABLED', true),
        'limit_per_user' => env('ACCOUNTS_PUBLIC_LOGIN_HISTORY_LIMIT', 10),
        'cleanup_enabled' => env('ACCOUNTS_PUBLIC_LOGIN_HISTORY_CLEANUP_ENABLED', true),
        'cleanup_daily_at' => env('ACCOUNTS_PUBLIC_LOGIN_HISTORY_CLEANUP_DAILY_AT', '03:00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Account Login History
    |--------------------------------------------------------------------------
    |
    | Admin login history should always be recorded by the future auth flow.
    | Cleanup may be disabled, but the default retention keeps recent security
    | context while avoiding unbounded local data growth.
    |
    */

    'admin_login_history' => [
        'cleanup_enabled' => env('ACCOUNTS_ADMIN_LOGIN_HISTORY_CLEANUP_ENABLED', true),
        'retention_days' => env('ACCOUNTS_ADMIN_LOGIN_HISTORY_RETENTION_DAYS', 30),
        'cleanup_daily_at' => env('ACCOUNTS_ADMIN_LOGIN_HISTORY_CLEANUP_DAILY_AT', '03:30'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Recovery Key
    |--------------------------------------------------------------------------
    |
    | Recovery keys are separate from email password resets. Future recovery
    | logic must store only a hash and enforce this cooldown before allowing
    | another successful recovery-key use.
    |
    */

    'recovery_key' => [
        'usage_cooldown_days' => env('ACCOUNTS_RECOVERY_KEY_USAGE_COOLDOWN_DAYS', 30),
    ],
];
