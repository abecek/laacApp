<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Public Registration
    |--------------------------------------------------------------------------
    |
    | Public registration is rate limited at the backend boundary. The shared
    | human-challenge provider can additionally enforce Turnstile, but the rate
    | limiter must protect the action regardless of frontend behavior.
    |
    */

    'registration' => [
        'rate_limit_per_minute' => env('ACCOUNTS_REGISTRATION_RATE_LIMIT_PER_MINUTE', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public Phone Numbers
    |--------------------------------------------------------------------------
    |
    | Global rules provide safe defaults for every calling code. Prefix rules
    | are optional overrides keyed by a calling code, not by profile country.
    |
    */

    'phone' => [
        'global_rules' => [
            'minimum_national_digits' => env('ACCOUNTS_PHONE_MINIMUM_NATIONAL_DIGITS', 4),
            'maximum_national_digits' => env('ACCOUNTS_PHONE_MAXIMUM_NATIONAL_DIGITS', 14),
            'maximum_total_digits' => env('ACCOUNTS_PHONE_MAXIMUM_TOTAL_DIGITS', 15),
            'use_numbering_plan_metadata' => env('ACCOUNTS_PHONE_USE_NUMBERING_PLAN_METADATA', true),
        ],
        'prefix_rules' => [
            // Example:
            // '+48' => ['minimum_national_digits' => 9, 'maximum_national_digits' => 9],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Verification
    |--------------------------------------------------------------------------
    |
    | Verification tokens are stored as deterministic hashes. Notifications are
    | sent synchronously for now. Future production deployments may choose to
    | queue email notifications or route them through async infrastructure.
    |
    */

    'email_verification' => [
        'token_ttl_minutes' => env('ACCOUNTS_EMAIL_VERIFICATION_TOKEN_TTL_MINUTES', 1440),
        'resend_cooldown_seconds' => env('ACCOUNTS_EMAIL_VERIFICATION_RESEND_COOLDOWN_SECONDS', 60),
        'resend_rate_limit_per_minute' => env(
            'ACCOUNTS_EMAIL_VERIFICATION_RESEND_RATE_LIMIT_PER_MINUTE',
            3,
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authenticated Email Change
    |--------------------------------------------------------------------------
    |
    | The current address remains active until the new mailbox confirms a
    | one-time request. The cooldown starts only after successful confirmation.
    |
    */

    'email_change' => [
        'enabled' => env('ACCOUNTS_EMAIL_CHANGE_ENABLED', true),
        'cooldown_days' => env('ACCOUNTS_EMAIL_CHANGE_COOLDOWN_DAYS', 30),
        'token_ttl_minutes' => env('ACCOUNTS_EMAIL_CHANGE_TOKEN_TTL_MINUTES', 60),
        'request_limit_per_period' => env('ACCOUNTS_EMAIL_CHANGE_REQUEST_LIMIT_PER_PERIOD', 3),
        'request_decay_seconds' => env('ACCOUNTS_EMAIL_CHANGE_REQUEST_DECAY_SECONDS', 3600),
        'confirm_limit_per_period' => env('ACCOUNTS_EMAIL_CHANGE_CONFIRM_LIMIT_PER_PERIOD', 5),
        'confirm_decay_seconds' => env('ACCOUNTS_EMAIL_CHANGE_CONFIRM_DECAY_SECONDS', 900),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public Login
    |--------------------------------------------------------------------------
    |
    | Public login can identify accounts by email, nickname, or either value.
    | Failed attempts are rate limited at the backend boundary.
    |
    */

    'login' => [
        'identifier' => env('ACCOUNTS_LOGIN_IDENTIFIER', 'email'),
        'failed_attempts_limit' => env('ACCOUNTS_LOGIN_FAILED_ATTEMPTS_LIMIT', 5),
        'failed_attempts_decay_seconds' => env('ACCOUNTS_LOGIN_FAILED_ATTEMPTS_DECAY_SECONDS', 900),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public Sessions
    |--------------------------------------------------------------------------
    |
    | Public web sessions are still handled by Laravel's session middleware.
    | These account-level aliases make the public session timeout explicit while
    | falling back to Laravel's standard SESSION_* values for compatibility.
    |
    */

    'session' => [
        'lifetime_minutes' => env(
            'ACCOUNTS_PUBLIC_SESSION_LIFETIME_MINUTES',
            env('SESSION_LIFETIME', 120),
        ),
        'expire_on_close' => env(
            'ACCOUNTS_PUBLIC_SESSION_EXPIRE_ON_CLOSE',
            env('SESSION_EXPIRE_ON_CLOSE', false),
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public Password Management
    |--------------------------------------------------------------------------
    |
    | Authenticated password changes and guest password resets use hashed,
    | one-time tokens. GET confirmation links only show forms or confirmation
    | screens; POST requests perform the actual password update.
    |
    */

    'password_change' => [
        'token_ttl_minutes' => env('ACCOUNTS_PASSWORD_CHANGE_TOKEN_TTL_MINUTES', 60),
        'request_rate_limit_per_minute' => env('ACCOUNTS_PASSWORD_CHANGE_RATE_LIMIT_PER_MINUTE', 3),
        'request_rate_limit_decay_seconds' => env('ACCOUNTS_PASSWORD_CHANGE_RATE_LIMIT_DECAY_SECONDS', 60),
        'confirm_rate_limit_per_period' => env('ACCOUNTS_PASSWORD_CHANGE_CONFIRM_RATE_LIMIT_PER_PERIOD', 5),
        'confirm_rate_limit_decay_seconds' => env('ACCOUNTS_PASSWORD_CHANGE_CONFIRM_RATE_LIMIT_DECAY_SECONDS', 300),
    ],

    'password_reset' => [
        'token_ttl_minutes' => env('ACCOUNTS_PASSWORD_RESET_TOKEN_TTL_MINUTES', 60),
        'request_rate_limit_per_minute' => env('ACCOUNTS_PASSWORD_RESET_RATE_LIMIT_PER_MINUTE', 3),
        'request_rate_limit_decay_seconds' => env('ACCOUNTS_PASSWORD_RESET_RATE_LIMIT_DECAY_SECONDS', 60),
        'submit_rate_limit_per_minute' => env('ACCOUNTS_PASSWORD_RESET_SUBMIT_RATE_LIMIT_PER_MINUTE', 5),
        'submit_rate_limit_decay_seconds' => env('ACCOUNTS_PASSWORD_RESET_SUBMIT_RATE_LIMIT_DECAY_SECONDS', 300),
    ],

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
        'display_limit' => env('ACCOUNTS_PUBLIC_LOGIN_HISTORY_DISPLAY_LIMIT', 50),
        'cleanup_enabled' => env('ACCOUNTS_PUBLIC_LOGIN_HISTORY_CLEANUP_ENABLED', true),
        'retention_days' => env('ACCOUNTS_PUBLIC_LOGIN_HISTORY_RETENTION_DAYS', 90),
        'cleanup_schedule' => env('ACCOUNTS_PUBLIC_LOGIN_HISTORY_CLEANUP_SCHEDULE', '0 3 * * *'),
        'cleanup_batch_size' => env('ACCOUNTS_PUBLIC_LOGIN_HISTORY_CLEANUP_BATCH_SIZE', 1000),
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
        'cleanup_schedule' => env('ACCOUNTS_ADMIN_LOGIN_HISTORY_CLEANUP_SCHEDULE', '30 3 * * *'),
        'cleanup_batch_size' => env('ACCOUNTS_ADMIN_LOGIN_HISTORY_CLEANUP_BATCH_SIZE', 1000),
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
        'lookup' => [
            'current_key_id' => env('ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID', ''),
            'keys' => env('ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS', ''),
        ],
        'usage_cooldown_days' => env('ACCOUNTS_RECOVERY_KEY_USAGE_COOLDOWN_DAYS', 30),
        'change_mode' => env('ACCOUNTS_RECOVERY_KEY_CHANGE_MODE', 'enabled'),
        'change_after_generation_cooldown_seconds' => env(
            'ACCOUNTS_RECOVERY_KEY_CHANGE_AFTER_GENERATION_COOLDOWN_SECONDS',
            2592000,
        ),
        'change_activation_delay_seconds' => env(
            'ACCOUNTS_RECOVERY_KEY_CHANGE_ACTIVATION_DELAY_SECONDS',
            604800,
        ),
        'change_schedule' => env('ACCOUNTS_RECOVERY_KEY_CHANGE_SCHEDULE', '*/15 * * * *'),
        'change_batch_size' => env('ACCOUNTS_RECOVERY_KEY_CHANGE_BATCH_SIZE', 100),
        'email_change_rate_limit_per_period' => env(
            'ACCOUNTS_RECOVERY_KEY_EMAIL_CHANGE_RATE_LIMIT_PER_PERIOD',
            5,
        ),
        'email_change_rate_limit_decay_seconds' => env(
            'ACCOUNTS_RECOVERY_KEY_EMAIL_CHANGE_RATE_LIMIT_DECAY_SECONDS',
            900,
        ),
        'email_change_source_rate_limit_per_period' => env(
            'ACCOUNTS_RECOVERY_KEY_EMAIL_CHANGE_SOURCE_RATE_LIMIT_PER_PERIOD',
            10,
        ),
        'email_change_source_rate_limit_decay_seconds' => env(
            'ACCOUNTS_RECOVERY_KEY_EMAIL_CHANGE_SOURCE_RATE_LIMIT_DECAY_SECONDS',
            3600,
        ),
    ],
];
