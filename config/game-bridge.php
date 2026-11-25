<?php

declare(strict_types=1);

return [
    // Enable the transport after installing source SQL/Lua; individual runtime features default to enabled.
    'enabled' => env('GAME_BRIDGE_ENABLED', false),
    'character_kick_enabled' => env('GAME_CHARACTER_KICK_ENABLED', true),
    'character_name_strike_enabled' => env('GAME_CHARACTER_NAME_STRIKE_ENABLED', false),
    'kick_on_name_strike' => env('GAME_CHARACTER_NAME_STRIKE_KICK', false),
    'security_report_hold_enabled' => env('GAME_SECURITY_REPORT_HOLD_ENABLED', false),
    'character_teleport_enabled' => env(
        'GAME_CHARACTER_TELEPORT_ENABLED',
        env('GAME_CHARACTER_TELEPORT_MODE') === 'read_write',
    ),
    'character_kick_ttl_seconds' => env('GAME_CHARACTER_KICK_TTL_SECONDS', 30),
    'character_kick_requests_per_minute' => env('GAME_CHARACTER_KICK_REQUESTS_PER_MINUTE', 10),
    'command_ttl_seconds' => env('GAME_BRIDGE_COMMAND_TTL_SECONDS', 120),
    'stale_after_seconds' => env('GAME_BRIDGE_STALE_AFTER_SECONDS', 15),
];
