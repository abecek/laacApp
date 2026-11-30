<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'profile' => [
        'rate_limit_enabled' => env('GAME_WORLD_PUBLIC_CHARACTER_INFO_PROFILE_RATE_LIMIT_ENABLED', true),
        'rate_limit_per_minute' => env('GAME_WORLD_ADVANCED_PROFILE_REQUESTS_PER_MINUTE', 60),
        'show_outfit' => env('GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_OUTFITS', false),
        'show_equipment' => env('GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_EQUIPMENT', false),
    ],
    'search' => [
        'minimum_length' => env('GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_MIN_LENGTH', 2),
        'maximum_length' => env('GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_MAX_LENGTH', 64),
        'results_per_page' => env('GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_RESULTS_PER_PAGE', 20),
        'guest_rate_limit' => env('GAME_WORLD_ADVANCED_GUEST_SEARCHES_PER_WINDOW', 60),
        'authenticated_rate_limit' => env('GAME_WORLD_ADVANCED_PLAYER_SEARCHES_PER_WINDOW', 120),
        'rate_limit_decay_seconds' => DurationEnvironment::read(
            'GAME_WORLD_ADVANCED_SEARCH_RATE_LIMIT_WINDOW_TIME',
            60,
        ),
    ],
    'highscores' => [
        'default_results_per_page' => env('GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_HIGHSCORES_PER_PAGE', 50),
        'allowed_results_per_page' => [25, 50, 100],
    ],
];
