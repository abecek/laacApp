<?php

declare(strict_types=1);

return [
    ['Player Accounts', 'Registration and login', [
        'PLAYER_ACCOUNTS_ADVANCED_REGISTRATION_ATTEMPTS_PER_MINUTE' => [
            'accounts.registration.rate_limit_per_minute', 'Registration attempts per minute', 'Limit public registration requests per minute.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'PLAYER_ACCOUNTS_REGISTRATION_LOGIN_LOGIN_IDENTIFIER' => [
            'accounts.login.identifier', 'Login identifier', 'Choose whether public accounts sign in with email, nickname or either.',
            'email', 'type' => 'choice', 'choices' => ['email', 'nickname', 'email_or_nickname'],
            'impact' => 'Changing the login identifier changes which account credential players must enter to sign '
                .'in.',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_LOGIN_FAILED_ATTEMPTS_LIMIT' => [
            'accounts.login.failed_attempts_limit', 'Failed login attempts', 'Maximum failed login attempts within the cooldown window.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
            'impact' => 'This changes how many failed sign-in attempts are allowed before throttling.',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_LOGIN_FAILURE_WINDOW_TIME' => [
            'accounts.login.failed_attempts_decay_seconds', 'Login failure window', 'Time before the failed-login quota is replenished.',
            900, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
            'impact' => 'This changes how long repeated sign-in failures count toward throttling.',
        ],
        'PLAYER_ACCOUNTS_REGISTRATION_LOGIN_SESSION_LIFETIME_TIME' => [
            'accounts.session.lifetime_minutes', 'Public session lifetime', 'Idle time before a public web session expires.',
            120, 'type' => 'duration', 'unit' => 'm', 'minimum' => 1, 'maximum' => 43200,
            'impact' => 'Longer public sessions give a leaked session token more time to be used.',
        ],
        'PLAYER_ACCOUNTS_REGISTRATION_LOGIN_SESSION_EXPIRE_ON_CLOSE' => [
            'accounts.session.expire_on_close', 'Expire public session on browser close', 'Issue a browser-session cookie for the public portal.',
            false, 'type' => 'boolean',
        ],
    ]],
    ['Player Accounts', 'Phone numbers', [
        'PLAYER_ACCOUNTS_ADVANCED_PHONE_MIN_NATIONAL_DIGITS' => [
            'accounts.phone.global_rules.minimum_national_digits', 'Minimum national digits', 'Minimum length of the national part of a phone number.',
            4, 'type' => 'integer', 'minimum' => 1, 'maximum' => 15,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PHONE_MAX_NATIONAL_DIGITS' => [
            'accounts.phone.global_rules.maximum_national_digits', 'Maximum national digits', 'Maximum length of the national part of a phone number.',
            14, 'type' => 'integer', 'minimum' => 1, 'maximum' => 15,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PHONE_MAX_TOTAL_DIGITS' => [
            'accounts.phone.global_rules.maximum_total_digits', 'Maximum phone digits', 'Maximum combined length of the country code and national number.',
            15, 'type' => 'integer', 'minimum' => 1, 'maximum' => 15,
        ],
        'PLAYER_ACCOUNTS_PHONE_EMAIL_PHONE_NUMBERING_PLAN_METADATA_ENABLED' => [
            'accounts.phone.global_rules.use_numbering_plan_metadata', 'Use numbering plan metadata', 'Validate phone numbers against their national numbering plans.',
            true, 'type' => 'boolean',
        ],
    ]],
    ['Player Accounts', 'Email verification', [
        'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_VERIFICATION_LINK_TTL_TIME' => [
            'accounts.email_verification.token_ttl_minutes', 'Email verification link validity', 'Lifetime of newly issued verification links.',
            1440, 'type' => 'duration', 'unit' => 'm', 'minimum' => 1, 'maximum' => 525600,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_EMAIL_VERIFICATION_RESEND_COOLDOWN_TIME' => [
            'accounts.email_verification.resend_cooldown_seconds', 'Email verification resend cooldown', 'Minimum interval before another verification message can be requested.',
            60, 'type' => 'duration', 'unit' => 's', 'minimum' => 0, 'maximum' => 86400,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_EMAIL_VERIFICATION_RESENDS_PER_MINUTE' => [
            'accounts.email_verification.resend_rate_limit_per_minute', 'Verification resend requests per minute', 'Limit verification mail resend requests per minute.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
    ]],
    ['Player Accounts', 'Email changes', [
        'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED' => [
            'accounts.email_change.enabled', 'Allow email changes', 'Allow verified players to request a new account email address.',
            false, 'type' => 'boolean',
            'impact' => 'This controls whether players can replace the email address used for verification and '
                .'recovery.',
        ],
        'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_COOLDOWN_TIME' => [
            'accounts.email_change.cooldown_days', 'Email change cooldown', 'Wait after a confirmed email change before allowing another request.',
            360, 'type' => 'duration', 'unit' => 'd', 'minimum' => 0, 'maximum' => 3650,
            'dependsOn' => 'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED',
        ],
        'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_LINK_TTL_TIME' => [
            'accounts.email_change.token_ttl_minutes', 'Email change link validity', 'Lifetime of new email-address confirmation links.',
            60, 'type' => 'duration', 'unit' => 'm', 'minimum' => 1, 'maximum' => 525600,
            'dependsOn' => 'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_REQUESTS_PER_WINDOW' => [
            'accounts.email_change.request_limit_per_period', 'Email change requests per window', 'Limit new email-change requests within the configured window.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
            'dependsOn' => 'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_REQUEST_WINDOW_TIME' => [
            'accounts.email_change.request_decay_seconds', 'Email change request window', 'Time before the email-change request quota resets.',
            3600, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
            'dependsOn' => 'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_CONFIRMATIONS_PER_WINDOW' => [
            'accounts.email_change.confirm_limit_per_period', 'Email change confirmations per window', 'Limit email-change confirmation attempts in one window.',
            10, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
            'dependsOn' => 'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_CONFIRMATION_WINDOW_TIME' => [
            'accounts.email_change.confirm_decay_seconds', 'Email change confirmation window', 'Time before the confirmation quota resets.',
            900, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
            'dependsOn' => 'PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED',
        ],
    ]],
    ['Player Accounts', 'Password change and reset', [
        'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_PASSWORD_CHANGE_LINK_TTL_TIME' => [
            'accounts.password_change.token_ttl_minutes', 'Password change link validity', 'Lifetime of newly issued signed-in password change confirmations.',
            60, 'type' => 'duration', 'unit' => 'm', 'minimum' => 1, 'maximum' => 525600,
            'impact' => 'Longer validity extends the period in which a leaked password change link could be used.',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_CHANGE_REQUESTS_PER_WINDOW' => [
            'accounts.password_change.request_rate_limit_per_minute', 'Password change requests per window', 'Limit password-change requests in the configured rate-limit window.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_CHANGE_REQUEST_WINDOW_TIME' => [
            'accounts.password_change.request_rate_limit_decay_seconds', 'Password change request window', 'Time before the password-change request quota resets.',
            60, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_CHANGE_CONFIRMATIONS_PER_WINDOW' => [
            'accounts.password_change.confirm_rate_limit_per_period', 'Password change confirmations per window', 'Limit attempts to consume password-change confirmations.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_CHANGE_CONFIRMATION_WINDOW_TIME' => [
            'accounts.password_change.confirm_rate_limit_decay_seconds', 'Password change confirmation window', 'Time before the password-change confirmation quota resets.',
            300, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
        ],
        'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_PASSWORD_RESET_LINK_TTL_TIME' => [
            'accounts.password_reset.token_ttl_minutes', 'Password reset link validity', 'Lifetime of newly issued guest reset links.',
            60, 'type' => 'duration', 'unit' => 'm', 'minimum' => 1, 'maximum' => 525600,
            'impact' => 'Longer validity extends the period in which a leaked password reset link could be used.',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_RESET_REQUESTS_PER_WINDOW' => [
            'accounts.password_reset.request_rate_limit_per_minute', 'Reset requests per window', 'Limit guest password-reset requests in the configured window.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_RESET_REQUEST_WINDOW_TIME' => [
            'accounts.password_reset.request_rate_limit_decay_seconds', 'Reset request window', 'Time before the guest password-reset request quota resets.',
            60, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_RESET_SUBMISSIONS_PER_WINDOW' => [
            'accounts.password_reset.submit_rate_limit_per_minute', 'Reset submissions per window', 'Limit attempts to submit a guest password reset.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_PASSWORD_RESET_SUBMISSION_WINDOW_TIME' => [
            'accounts.password_reset.submit_rate_limit_decay_seconds', 'Reset submission window', 'Time before the password-reset submission quota resets.',
            300, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
        ],
    ]],
    ['Player Accounts', 'Two-factor authentication', [
        'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED' => [
            'public-two-factor.enabled', 'Public two-factor authentication', 'Offer TOTP to public accounts.',
            true, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Disabling two-factor authentication removes the authenticator challenge from player sign-in.',
        ],
        'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_REQUIRED' => [
            'public-two-factor.required', 'Require public two-factor authentication', 'Require players to enroll in TOTP to use protected account features.',
            false, 'type' => 'boolean',
            'dependsOn' => 'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED', 'confirm' => true,
            'impact' => 'Requiring two-factor authentication makes players enroll before using areas that '
                .'enforce the requirement.',
        ],
        'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ISSUER' => [
            'public-two-factor.issuer', 'Authenticator issuer', 'Name shown in authenticator apps for newly enrolled public accounts.',
            'LAAC Account Maker',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RECOVERY_CODE_COUNT' => [
            'public-two-factor.recovery_code_count', '2FA recovery codes', 'Number of recovery codes generated for new sets.',
            10, 'type' => 'integer', 'minimum' => 6, 'maximum' => 20,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_TOTP_STEP_TOLERANCE' => [
            'public-two-factor.code_window', 'TOTP clock tolerance', 'Number of adjacent 30-second TOTP steps accepted.',
            1, 'type' => 'choice', 'minimum' => 0, 'maximum' => 2,
            'impact' => 'A wider tolerance accepts authenticator codes farther from the current time step.',
            'choices' => [0, 1, 2],
            'choiceLabels' => [0 => 'Current step only', 1 => 'One step either side (30s)', 2 => 'Two steps either side (60s)'],
        ],
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_CHALLENGE_TTL_TIME' => [
            'public-two-factor.challenge_ttl_minutes', '2FA challenge lifetime', 'Time to complete a public login challenge.',
            5, 'type' => 'duration', 'unit' => 'm', 'minimum' => 1, 'maximum' => 30,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_CHALLENGE_ATTEMPTS' => [
            'public-two-factor.challenge_attempts', '2FA challenge attempts', 'Maximum attempts to complete a login challenge.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 20,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_REQUEST_LIMIT' => [
            'public-two-factor.reset_attempts', '2FA reset request limit', 'Limit public 2FA reset requests in the configured window.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 20,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_REQUEST_WINDOW_TIME' => [
            'public-two-factor.reset_decay_seconds', '2FA reset request window', 'Time until the 2FA reset request quota resets.',
            3600, 'type' => 'duration', 'unit' => 's', 'minimum' => 60, 'maximum' => 86400,
        ],
        'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_RESET_DELAY_TIME' => [
            'public-two-factor.reset_delay_minutes', '2FA reset delay', 'Waiting time before a new approved public reset becomes eligible.',
            15, 'type' => 'duration', 'unit' => 'm', 'minimum' => 5, 'maximum' => 1440,
            'impact' => 'A shorter delay gives account owners less time to respond to a two-factor reset request.',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_SCHEDULE' => [
            'public-two-factor.reset_schedule', '2FA reset schedule', 'Five-part cron expression for processing eligible approved resets.',
            '* * * * *', 'type' => 'cron',
            'dependsOn' => 'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_BATCH_SIZE' => [
            'public-two-factor.reset_batch_size', '2FA reset batch size',
            'Maximum approved 2FA resets processed per run.',
            100,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
            'dependsOn' => 'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED',
        ],
    ]],
    ['Player Accounts', 'Recovery keys', [
        'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_RECOVERY_KEY_REUSE_COOLDOWN_TIME' => [
            'accounts.recovery_key.usage_cooldown_days', 'Recovery-key reuse cooldown', 'Minimum delay between successful uses of a recovery key.',
            3, 'type' => 'duration', 'unit' => 'd', 'minimum' => 0, 'maximum' => 3650,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_REPLACEMENT_COOLDOWN_TIME' => [
            'accounts.recovery_key.change_after_generation_cooldown_seconds', 'Recovery-key replacement cooldown', 'Wait after creating a key before another replacement can be requested.',
            2592000, 'type' => 'duration', 'unit' => 's', 'minimum' => 0, 'maximum' => 315360000,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_ACTIVATION_DELAY_TIME' => [
            'accounts.recovery_key.change_activation_delay_seconds', 'Recovery-key activation delay', 'Waiting time before a newly approved replacement can become active.',
            604800, 'type' => 'duration', 'unit' => 's', 'minimum' => 0, 'maximum' => 315360000,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_ACTIVATION_SCHEDULE' => [
            'accounts.recovery_key.change_schedule', 'Recovery-key activation schedule', 'Five-part cron expression for activating due replacement keys.',
            '*/15 * * * *', 'type' => 'cron',
        ],
        'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_RECOVERY_KEY_CHANGE_MODE' => [
            'accounts.recovery_key.change_mode', 'Recovery key change mode',
            'Control whether players can request a replacement recovery key.',
            'enabled', 'type' => 'choice', 'choices' => ['enabled', 'disabled', 'shop'],
            'impact' => 'This changes the proof required to replace an account recovery key.',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_CHANGE_BATCH_SIZE' => [
            'accounts.recovery_key.change_batch_size', 'Recovery key change batch size',
            'Maximum eligible replacement keys activated per run.',
            100, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_REQUEST_LIMIT' => [
            'accounts.recovery_key.email_change_rate_limit_per_period', 'Recovery email request limit',
            'Maximum recovery email changes per account in the configured window.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_SOURCE_REQUEST_LIMIT' => [
            'accounts.recovery_key.email_change_source_rate_limit_per_period', 'Recovery email source request limit',
            'Maximum recovery email changes per source in the configured window.',
            10, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_WINDOW_TIME' => [
            'accounts.recovery_key.email_change_rate_limit_decay_seconds', 'Recovery email request window',
            'Window for the per-account recovery email limit.',
            900, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_SOURCE_WINDOW_TIME' => [
            'accounts.recovery_key.email_change_source_rate_limit_decay_seconds',
            'Recovery email source request window',
            'Window for the per-source recovery email limit.',
            3600, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
        ],
    ]],
    ['Player Accounts', 'Login history', [
        'PLAYER_ACCOUNTS_LOGIN_HISTORY_PUBLIC_ENABLED' => [
            'accounts.public_login_history.enabled', 'Public login history', 'Record public login events and make them available to players.',
            true, 'type' => 'boolean',
        ],
        'PLAYER_ACCOUNTS_LOGIN_HISTORY_VISIBLE_ENTRIES' => [
            'accounts.public_login_history.display_limit', 'Visible login history entries', 'Maximum login events displayed in the player account.',
            50, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
        'PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_ENABLED' => [
            'accounts.public_login_history.cleanup_enabled', 'Prune login history', 'Allow the scheduler to remove eligible old public login events.',
            true, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Enabling cleanup permanently deletes player login records older than the configured '
                .'retention.',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_RETENTION_TIME' => [
            'accounts.public_login_history.retention_days', 'Login history retention', 'Age above which existing login records may be removed.',
            30, 'type' => 'duration', 'unit' => 'd', 'minimum' => 1, 'maximum' => 3650, 'confirm' => true,
            'impact' => 'Shorter retention can permanently remove older player login history.',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_SCHEDULE' => [
            'accounts.public_login_history.cleanup_schedule', 'Login history cleanup schedule', 'Five-part cron expression for pruning public login history.',
            '0 3 * * *', 'type' => 'cron',
            'dependsOn' => 'PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_ENABLED',
        ],
        'PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_BATCH_SIZE' => [
            'accounts.public_login_history.cleanup_batch_size', 'Player login history cleanup batch size',
            'Maximum player login events removed per cleanup run.',
            1000,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 10000,
            'dependsOn' => 'PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_ENABLED',
        ],
    ]],
];
