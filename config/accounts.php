<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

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
        'rate_limit_per_minute' => env('PLAYER_ACCOUNTS_ADVANCED_REGISTRATION_ATTEMPTS_PER_MINUTE', 5),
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
            'minimum_national_digits' => env('PLAYER_ACCOUNTS_ADVANCED_PHONE_MIN_NATIONAL_DIGITS', 4),
            'maximum_national_digits' => env('PLAYER_ACCOUNTS_ADVANCED_PHONE_MAX_NATIONAL_DIGITS', 14),
            'maximum_total_digits' => env('PLAYER_ACCOUNTS_ADVANCED_PHONE_MAX_TOTAL_DIGITS', 15),
            'use_numbering_plan_metadata' => env(
                'PLAYER_ACCOUNTS_PHONE_EMAIL_PHONE_NUMBERING_PLAN_METADATA_ENABLED',
                true,
            ),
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
        'token_ttl_minutes' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_VERIFICATION_LINK_TTL_TIME',
            1440,
        ),
        'resend_cooldown_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_EMAIL_VERIFICATION_RESEND_COOLDOWN_TIME',
            60,
        ),
        'resend_rate_limit_per_minute' => env(
            'PLAYER_ACCOUNTS_ADVANCED_EMAIL_VERIFICATION_RESENDS_PER_MINUTE',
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
        'enabled' => env('PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED', true),
        'cooldown_days' => DurationEnvironment::read('PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_COOLDOWN_TIME', 30),
        'token_ttl_minutes' => DurationEnvironment::read('PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_LINK_TTL_TIME', 60),
        'request_limit_per_period' => env('PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_REQUESTS_PER_WINDOW', 3),
        'request_decay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_REQUEST_WINDOW_TIME',
            3600,
        ),
        'confirm_limit_per_period' => env('PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_CONFIRMATIONS_PER_WINDOW', 5),
        'confirm_decay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_CONFIRMATION_WINDOW_TIME',
            900,
        ),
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
        'identifier' => env('PLAYER_ACCOUNTS_REGISTRATION_LOGIN_LOGIN_IDENTIFIER', 'email'),
        'failed_attempts_limit' => env('PLAYER_ACCOUNTS_ADVANCED_LOGIN_FAILED_ATTEMPTS_LIMIT', 5),
        'failed_attempts_decay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_LOGIN_FAILURE_WINDOW_TIME',
            900,
        ),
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
        'lifetime_minutes' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_REGISTRATION_LOGIN_SESSION_LIFETIME_TIME',
            120,
            'SESSION_LIFETIME_TIME',
        ),
        'expire_on_close' => env(
            'PLAYER_ACCOUNTS_REGISTRATION_LOGIN_SESSION_EXPIRE_ON_CLOSE',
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
        'token_ttl_minutes' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_PASSWORD_CHANGE_LINK_TTL_TIME',
            60,
        ),
        'request_rate_limit_per_minute' => env('PLAYER_ACCOUNTS_ADVANCED_PASSWORD_CHANGE_REQUESTS_PER_WINDOW', 3),
        'request_rate_limit_decay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_CHANGE_REQUEST_WINDOW_TIME',
            60,
        ),
        'confirm_rate_limit_per_period' => env('PLAYER_ACCOUNTS_ADVANCED_PASSWORD_CHANGE_CONFIRMATIONS_PER_WINDOW', 5),
        'confirm_rate_limit_decay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_CHANGE_CONFIRMATION_WINDOW_TIME',
            300,
        ),
    ],

    'password_reset' => [
        'token_ttl_minutes' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_PASSWORD_RESET_LINK_TTL_TIME',
            60,
        ),
        'request_rate_limit_per_minute' => env('PLAYER_ACCOUNTS_ADVANCED_PASSWORD_RESET_REQUESTS_PER_WINDOW', 3),
        'request_rate_limit_decay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_RESET_REQUEST_WINDOW_TIME',
            60,
        ),
        'submit_rate_limit_per_minute' => env('PLAYER_ACCOUNTS_ADVANCED_PASSWORD_RESET_SUBMISSIONS_PER_WINDOW', 5),
        'submit_rate_limit_decay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_RESET_SUBMISSION_WINDOW_TIME',
            300,
        ),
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
        'enabled' => env('PLAYER_ACCOUNTS_LOGIN_HISTORY_PUBLIC_ENABLED', true),
        'display_limit' => env('PLAYER_ACCOUNTS_LOGIN_HISTORY_VISIBLE_ENTRIES', 50),
        'cleanup_enabled' => env('PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_ENABLED', true),
        'retention_days' => DurationEnvironment::read('PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_RETENTION_TIME', 90),
        'cleanup_schedule' => env('PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_SCHEDULE', '0 3 * * *'),
        'cleanup_batch_size' => env('PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_BATCH_SIZE', 1000),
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
        'cleanup_enabled' => env('ADMIN_SECURITY_LOGIN_HISTORY_CLEANUP_ENABLED', true),
        'retention_days' => DurationEnvironment::read('ADMIN_SECURITY_LOGIN_HISTORY_RETENTION_TIME', 30),
        'cleanup_schedule' => env('ADMIN_SECURITY_ADVANCED_LOGIN_HISTORY_CLEANUP_SCHEDULE', '30 3 * * *'),
        'cleanup_batch_size' => env('ADMIN_SECURITY_ADVANCED_LOGIN_HISTORY_CLEANUP_BATCH_SIZE', 1000),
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
        'usage_cooldown_days' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_RECOVERY_KEY_REUSE_COOLDOWN_TIME',
            30,
        ),
        'change_mode' => env('PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_RECOVERY_KEY_CHANGE_MODE', 'enabled'),
        'change_after_generation_cooldown_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_REPLACEMENT_COOLDOWN_TIME',
            2592000,
        ),
        'change_activation_delay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_ACTIVATION_DELAY_TIME',
            604800,
        ),
        'change_schedule' => env('PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_ACTIVATION_SCHEDULE', '*/15 * * * *'),
        'change_batch_size' => env('PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_CHANGE_BATCH_SIZE', 100),
        'email_change_rate_limit_per_period' => env(
            'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_REQUEST_LIMIT',
            5,
        ),
        'email_change_rate_limit_decay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_WINDOW_TIME',
            900,
        ),
        'email_change_source_rate_limit_per_period' => env(
            'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_SOURCE_REQUEST_LIMIT',
            10,
        ),
        'email_change_source_rate_limit_decay_seconds' => DurationEnvironment::read(
            'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_SOURCE_WINDOW_TIME',
            3600,
        ),
    ],
];
