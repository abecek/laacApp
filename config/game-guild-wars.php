<?php

declare(strict_types=1);

return [
    'duration_days' => env('GAME_GUILD_WARS_DURATION_DAYS', '1,3,7,14'),
    'frag_limits' => env('GAME_GUILD_WARS_FRAG_LIMITS', '25,50,100,200'),
    'default_duration_days' => env('GAME_GUILD_WARS_DEFAULT_DURATION_DAYS', 7),
    'default_frag_limit' => env('GAME_GUILD_WARS_DEFAULT_FRAG_LIMIT', 100),
    'proposal_ttl_hours' => env('GAME_GUILD_WARS_PROPOSAL_TTL_HOURS', 72),
    'peace_ttl_hours' => env('GAME_GUILD_WARS_PEACE_TTL_HOURS', 24),
    'unilateral_enabled' => env('GAME_GUILD_WARS_UNILATERAL_ENABLED', false),
    'unilateral_notice_minutes' => env('GAME_GUILD_WARS_UNILATERAL_NOTICE_MINUTES', 1440),
    'surrender_after_days' => env('GAME_GUILD_WARS_SURRENDER_AFTER_DAYS', 1),
    'surrender_sides' => env('GAME_GUILD_WARS_SURRENDER_SIDES', 'both'),
];
