<?php

declare(strict_types=1);

return [
    'maximum_results' => env('GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_HIGHSCORES_MAX_RESULTS', 200),
    // Driver => literal profile key => settings. Omit categories to enable all profile-supported categories.
    'profiles' => [
        // 'tfs' => ['nekiro-1.5-8.6' => ['categories' => ['level', 'magic_level'], 'default_category' => 'level']],
    ],
];
