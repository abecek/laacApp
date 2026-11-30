<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    // Enable the transport after installing source SQL/Lua; individual runtime features default to enabled.
    'enabled' => env('GAME_BRIDGE_ENABLED', false),
    'character_kick_enabled' => env('GAME_ACCOUNTS_CHARACTERS_MODERATION_CHARACTER_KICK_ENABLED', true),
    'character_name_strike_enabled' => env('GAME_ACCOUNTS_CHARACTERS_MODERATION_NAME_STRIKE_ENABLED', false),
    'kick_on_name_strike' => env('GAME_ACCOUNTS_CHARACTERS_MODERATION_NAME_STRIKE_KICK_ENABLED', false),
    'security_report_hold_enabled' => env('PLAYER_ACCOUNTS_SECURITY_REPORT_HOLD_ENABLED', false),
    'character_teleport_enabled' => env('GAME_ACCOUNTS_CHARACTERS_MODERATION_CHARACTER_TELEPORT_ENABLED', false),
    'character_kick_ttl_seconds' => DurationEnvironment::read('GAME_ACCOUNTS_CHARACTERS_ADVANCED_CHARACTER_KICK_TTL_TIME', 30),
    'character_kick_requests_per_minute' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_CHARACTER_KICK_REQUESTS_PER_MINUTE', 10),
    'command_ttl_seconds' => DurationEnvironment::read('GAME_BRIDGE_COMMAND_TTL_TIME', 120),
    'stale_after_seconds' => DurationEnvironment::read('GAME_BRIDGE_STALE_AFTER_TIME', 15),
];
