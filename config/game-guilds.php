<?php

declare(strict_types=1);

return [
    'account_burst' => env('GAME_GUILDS_ACCOUNT_BURST', 3),
    'guild_burst' => env('GAME_GUILDS_GUILD_BURST', 3),
    'admin_burst' => env('GAME_GUILDS_ADMIN_BURST', 10),
    'notification_backlog' => env('GAME_GUILDS_NOTIFICATION_BACKLOG', 100),
    // Requires the engine refresh extension and bridge SQL 007; false explicitly retains offline-only v1 commands.
    'name_strike_mail_enabled' => env('GAME_GUILDS_NAME_STRIKE_MAIL_ENABLED', false),
    'rename_enabled' => env('GAME_GUILDS_RENAME_ENABLED', false),
    'rename_cooldown_days' => env('GAME_GUILDS_RENAME_COOLDOWN_DAYS', 30),
    'runtime_enabled' => env('GAME_GUILDS_RUNTIME_ENABLED', true),
    'lifecycle_enabled' => env('GAME_GUILDS_LIFECYCLE_ENABLED', true),
    'deletion_delay_hours' => env('GAME_GUILDS_DELETION_DELAY_HOURS', 24),
    'enabled' => env('GAME_GUILDS_ENABLED', true),
    'creation_enabled' => env('GAME_GUILDS_CREATION_ENABLED', true),
    'management_enabled' => env('GAME_GUILDS_MANAGEMENT_ENABLED', true),
    'wars_enabled' => env('GAME_GUILD_WARS_ENABLED', true),
    // Engine-memory changes must not be advertised as applied by a SQL-only integration.
    'wars_writes_enabled' => env('GAME_GUILD_WARS_WRITES_ENABLED', false),
    'sync_enabled' => env('GAME_GUILDS_SYNC_ENABLED', true),
    'sync_schedule' => env('GAME_GUILDS_SYNC_SCHEDULE', '*/5 * * * *'),
    'wars_sync_enabled' => env('GAME_GUILD_WARS_SYNC_ENABLED', true),
    'wars_sync_schedule' => env('GAME_GUILD_WARS_SYNC_SCHEDULE', '*/5 * * * *'),
    'maximum_rows' => env('GAME_GUILDS_MAXIMUM_ROWS', 100000),
    'minimum_level' => env('GAME_GUILDS_MINIMUM_LEVEL', 20),
    'premium_required' => env('GAME_GUILDS_PREMIUM_REQUIRED', false),
    'minimum_character_age_days' => env('GAME_GUILDS_MINIMUM_CHARACTER_AGE_DAYS', 0),
    'maximum_led_per_account' => env('GAME_GUILDS_MAXIMUM_LED_PER_ACCOUNT', 1),
    'creation_cooldown_hours' => env('GAME_GUILDS_CREATION_COOLDOWN_HOURS', 24),
    'name_minimum_length' => env('GAME_GUILDS_NAME_MINIMUM_LENGTH', 4),
    'name_maximum_length' => env('GAME_GUILDS_NAME_MAXIMUM_LENGTH', 29),
    'name_forbidden_fragments' => env('GAME_GUILDS_NAME_FORBIDDEN_FRAGMENTS', ''),
    'short_description_maximum_length' => env('GAME_GUILDS_SHORT_DESCRIPTION_MAXIMUM_LENGTH', 38),
    'description_maximum_length' => env('GAME_GUILDS_DESCRIPTION_MAXIMUM_LENGTH', 5000),
    'maximum_members' => env('GAME_GUILDS_MAXIMUM_MEMBERS', 250),
    'invitation_days' => env('GAME_GUILDS_INVITATION_DAYS', 7),
    'requests_per_hour' => env('GAME_GUILDS_REQUESTS_PER_HOUR', 20),
    'creation_requests_per_hour' => env('GAME_GUILDS_CREATION_REQUESTS_PER_HOUR', 3),
    'avatar_size' => env('GAME_GUILDS_AVATAR_SIZE', 128),
    'avatar_max_kb' => env('GAME_GUILDS_AVATAR_MAX_KB', 256),
];
