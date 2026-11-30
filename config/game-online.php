<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'maximum_characters' => env('GAME_WORLD_ADVANCED_MAXIMUM_ONLINE_CHARACTERS', 50_000),
    'stale_after_seconds' => DurationEnvironment::read('GAME_WORLD_ADVANCED_ONLINE_SNAPSHOT_MAX_AGE_TIME', 180),
    'results_per_page' => env('GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_ONLINE_PER_PAGE', 50),
    'page_size_options' => [25, 50, 100],
    'chart_enabled' => env('GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_ONLINE_CHART_ENABLED', false),
];
