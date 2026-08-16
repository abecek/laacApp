<?php

declare(strict_types=1);

$defaultWorldKey = strtolower(trim((string) env('GAME_SERVER_KEY', 'primary')));

return [
    /*
    |--------------------------------------------------------------------------
    | Public Game Worlds
    |--------------------------------------------------------------------------
    |
    | Public reads use a world registry even while the integration runtime has
    | one active game database. The world remains an internal server scope; a
    | future multi-world milestone must add explicit world-aware public routes.
    |
    */
    'default' => $defaultWorldKey,
    'worlds' => [
        $defaultWorldKey => [
            'name' => env('GAME_WORLD_NAME', 'Primary'),
            'server_key' => $defaultWorldKey,
            'public' => env('GAME_WORLD_PUBLIC', true),
        ],
    ],
];
