<?php

declare(strict_types=1);

return [
    'panel_path' => env('ADMIN_PANEL_PATH', 'admin'),

    'seed' => [
        'nickname' => env('ADMIN_SEED_NICKNAME'),
        'email' => env('ADMIN_SEED_EMAIL'),
        'password' => env('ADMIN_SEED_PASSWORD'),
    ],

    'login' => [
        'max_attempts' => (int) env('ADMIN_LOGIN_MAX_ATTEMPTS', 5),
        'decay_seconds' => (int) env('ADMIN_LOGIN_DECAY_SECONDS', 60),
    ],

    'activation' => [
        'token_ttl_hours' => (int) env('ADMIN_ACTIVATION_TOKEN_TTL_HOURS', 24),
    ],
];
