<?php

declare(strict_types=1);

return [
    'maximum_characters' => env('GAME_ONLINE_MAXIMUM_CHARACTERS', 50_000),
    'stale_after_seconds' => env('GAME_ONLINE_STALE_AFTER_SECONDS', 180),
    'results_per_page' => env('GAME_ONLINE_RESULTS_PER_PAGE', 50),
    'page_size_options' => [25, 50, 100],
    'chart_enabled' => env('GAME_ONLINE_CHART_ENABLED', false),
];
