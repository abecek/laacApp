<?php

declare(strict_types=1);

return [
    'provider' => env('HUMAN_CHALLENGE_PROVIDER', 'disabled'),

    'protected_purposes' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'HUMAN_CHALLENGE_PROTECTED_PURPOSES',
            implode(',', [
                'admin-login',
                'login',
                'registration',
                'password-reset-request',
                'email-verification-resend',
                'email-change-request',
                'recovery-key-email-change',
                'two-factor-recovery',
                'support-ticket-create-guest',
                'support-ticket-reply-guest',
            ]),
        )),
    ))),

    'turnstile' => [
        'testing_enabled' => env('TURNSTILE_TESTING_ENABLED', false),
        'siteverify_url' => env(
            'TURNSTILE_SITEVERIFY_URL',
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        ),
        'site_key' => env('TURNSTILE_SITE_KEY', ''),
        'secret_key' => env('TURNSTILE_SECRET_KEY', ''),
        'allowed_hostnames' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TURNSTILE_ALLOWED_HOSTNAMES', 'laac.test')),
        ))),
        'connect_timeout_seconds' => env('TURNSTILE_CONNECT_TIMEOUT_SECONDS', 2),
        'timeout_seconds' => env('TURNSTILE_TIMEOUT_SECONDS', 5),
        'language_fallback' => 'en',
        'language_map' => [
            'en' => 'en',
            'pl' => 'pl',
            'br' => 'pt-br',
        ],
    ],
];
