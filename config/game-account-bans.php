<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    // Source-owned bridge writes are the default; direct PHP writes require an explicit legacy-mode selection.
    'write_mode' => env('GAME_ACCOUNT_BANS_WRITE_MODE', 'bridge'),
    'sync_enabled' => env('GAME_ACCOUNTS_CHARACTERS_BANS_SYNC_ENABLED', true),
    'schedule' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_SYNC_SCHEDULE', '*/5 * * * *'),
    'public_badge' => env('GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_SUSPENSION_BADGE', true),
    'access_mode' => env('GAME_ACCOUNTS_CHARACTERS_BANS_MODE', 'read_write'),
    'moderator_character_id' => env('GAME_ACCOUNT_BANS_MODERATOR_CHARACTER_ID'),
    'maximum_rows' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_MAXIMUM_ROWS', 10_000),
    'history_maximum_rows' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_HISTORY_MAXIMUM_ROWS', 10_000),
    'stale_after_seconds' => DurationEnvironment::read('GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_STALE_AFTER_TIME', 900),
];
