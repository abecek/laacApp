<?php

declare(strict_types=1);

return [
    // Source-owned bridge writes are the default; direct PHP writes require an explicit legacy-mode selection.
    'write_mode' => env('GAME_ACCOUNT_BANS_WRITE_MODE', 'bridge'),
    'sync_enabled' => env('GAME_ACCOUNT_BANS_SYNC_ENABLED', true),
    'schedule' => env('GAME_ACCOUNT_BANS_SYNC_SCHEDULE', '*/5 * * * *'),
    'public_badge' => env('GAME_ACCOUNT_BANS_PUBLIC_BADGE', true),
    'writes_enabled' => env('GAME_ACCOUNT_BANS_WRITES_ENABLED', true),
    'moderator_character_id' => env('GAME_ACCOUNT_BANS_MODERATOR_CHARACTER_ID'),
    'maximum_rows' => env('GAME_ACCOUNT_BANS_MAXIMUM_ROWS', 10_000),
    'history_maximum_rows' => env('GAME_ACCOUNT_BANS_HISTORY_MAXIMUM_ROWS', 10_000),
    'stale_after_seconds' => env('GAME_ACCOUNT_BANS_STALE_AFTER_SECONDS', 900),
];
