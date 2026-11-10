<?php

declare(strict_types=1);

return [
    // Explicit opt-in: source tables/procedures and the Lua consumer must first be installed by the operator.
    'enabled' => env('GAME_BRIDGE_ENABLED', false),
    'command_ttl_seconds' => env('GAME_BRIDGE_COMMAND_TTL_SECONDS', 120),
    'stale_after_seconds' => env('GAME_BRIDGE_STALE_AFTER_SECONDS', 15),
];
