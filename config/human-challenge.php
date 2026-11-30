<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'provider' => env('INTEGRATIONS_TURNSTILE_PROVIDER', 'disabled'),

    'protected_purposes' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'INTEGRATIONS_TURNSTILE_PROTECTED_FORMS',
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
        'site_key' => env('INTEGRATIONS_TURNSTILE_SITE_KEY', ''),
        'secret_key' => env('INTEGRATIONS_TURNSTILE_SECRET_KEY', ''),
        'allowed_hostnames' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES', 'laac.test')),
        ))),
        'connect_timeout_seconds' => DurationEnvironment::read('INTEGRATIONS_TURNSTILE_CONNECT_TIMEOUT_TIME', 2),
        'timeout_seconds' => DurationEnvironment::read('INTEGRATIONS_TURNSTILE_TIMEOUT_TIME', 5),
        'language_fallback' => 'en',
        'language_map' => [
            'en' => 'en',
            'pl' => 'pl',
            'br' => 'pt-br',
        ],
    ],
];
