<?php

declare(strict_types=1);

return [
    'profile' => [
        'rate_limit_enabled' => env('GAME_CHARACTER_PROFILE_RATE_LIMIT_ENABLED', true),
        'rate_limit_per_minute' => env('GAME_CHARACTER_PROFILE_RATE_LIMIT_PER_MINUTE', 60),
        'show_outfit' => env('GAME_CHARACTER_SHOW_OUTFIT', false),
        'show_equipment' => env('GAME_CHARACTER_SHOW_EQUIPMENT', false),
    ],
    'search' => [
        'minimum_length' => env('GAME_CHARACTER_SEARCH_MINIMUM_LENGTH', 2),
        'maximum_length' => env('GAME_CHARACTER_SEARCH_MAXIMUM_LENGTH', 64),
        'results_per_page' => env('GAME_CHARACTER_SEARCH_RESULTS_PER_PAGE', 20),
        'guest_rate_limit' => env('GAME_CHARACTER_SEARCH_GUEST_RATE_LIMIT_PER_MINUTE', 60),
        'authenticated_rate_limit' => env('GAME_CHARACTER_SEARCH_AUTH_RATE_LIMIT_PER_MINUTE', 120),
        'rate_limit_decay_seconds' => env('GAME_CHARACTER_SEARCH_RATE_LIMIT_DECAY_SECONDS', 60),
    ],
    'highscores' => [
        'default_results_per_page' => env('GAME_CHARACTER_HIGHSCORES_RESULTS_PER_PAGE', 50),
        'allowed_results_per_page' => [25, 50, 100],
    ],
];
