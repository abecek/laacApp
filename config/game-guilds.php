<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;
use App\Application\Settings\SizeEnvironment;

return [
    'account_burst' => env('GUILDS_WARS_ADVANCED_ACCOUNT_BURST', 3),
    'guild_burst' => env('GUILDS_WARS_ADVANCED_GUILD_BURST', 3),
    'admin_burst' => env('GUILDS_WARS_ADVANCED_ADMIN_BURST', 10),
    'notification_backlog' => env('GUILDS_WARS_ADVANCED_NOTIFICATION_BACKLOG', 100),
    // Requires the engine refresh extension and bridge SQL 007; false explicitly retains offline-only v1 commands.
    'name_strike_mail_enabled' => env('GUILDS_WARS_LIFECYCLE_NOTICES_NAME_STRIKE_MAIL_ENABLED', true),
    'rename_enabled' => env('GUILDS_WARS_LIFECYCLE_NOTICES_RENAME_ENABLED', false),
    'rename_cooldown_days' => DurationEnvironment::read('GUILDS_WARS_LIFECYCLE_NOTICES_RENAME_COOLDOWN_TIME', 30),
    'write_backend' => env('GUILDS_WARS_ADVANCED_GUILD_WRITE_BACKEND', 'bridge'),
    'mode' => env('GUILDS_WARS_GUILDS_MODE', 'read_write'),
    'lifecycle_enabled' => env('GUILDS_WARS_LIFECYCLE_NOTICES_AUTOMATION_ENABLED', true),
    'deletion_delay_hours' => DurationEnvironment::read('GUILDS_WARS_LIFECYCLE_NOTICES_DISSOLUTION_DELAY_TIME', 72),
    'enabled' => env('GUILDS_WARS_GUILDS_PUBLIC_ENABLED', true),
    'creation_enabled' => env('GUILDS_WARS_GUILDS_CREATION_ENABLED', true),
    'management_enabled' => env('GUILDS_WARS_GUILDS_MANAGEMENT_ENABLED', true),
    'wars_enabled' => env('GUILDS_WARS_WARS_ENABLED', true),
    // Engine-memory changes must not be advertised as applied by a SQL-only integration.
    'wars_mode' => env('GUILDS_WARS_WARS_MODE', 'read'),
    'sync_enabled' => env('GUILDS_WARS_ADVANCED_GUILD_SYNC_ENABLED', true),
    'sync_schedule' => env('GUILDS_WARS_ADVANCED_GUILD_SYNC_SCHEDULE', '*/5 * * * *'),
    'wars_sync_enabled' => env('GUILDS_WARS_ADVANCED_WAR_SYNC_ENABLED', true),
    'wars_sync_schedule' => env('GUILDS_WARS_ADVANCED_WAR_SYNC_SCHEDULE', '*/5 * * * *'),
    'maximum_rows' => env('GUILDS_WARS_ADVANCED_GUILD_MAXIMUM_ROWS', 100000),
    'minimum_level' => env('GUILDS_WARS_GUILDS_CREATION_MIN_LEVEL', 20),
    'premium_required' => env('GUILDS_WARS_GUILDS_CREATION_PREMIUM_REQUIRED', false),
    'minimum_character_age_days' => DurationEnvironment::read('GUILDS_WARS_GUILDS_CREATION_MIN_CHARACTER_AGE_TIME', 0),
    'maximum_led_per_account' => env('GUILDS_WARS_GUILDS_MAX_LED_PER_ACCOUNT', 1),
    'creation_cooldown_hours' => DurationEnvironment::read('GUILDS_WARS_GUILDS_CREATION_COOLDOWN_TIME', 24),
    'name_minimum_length' => env('GUILDS_WARS_GUILDS_NAME_MIN_LENGTH', 4),
    'name_maximum_length' => env('GUILDS_WARS_GUILDS_NAME_MAX_LENGTH', 29),
    'name_forbidden_fragments' => env('GUILDS_WARS_GUILDS_NAME_RESERVED_FRAGMENTS', ''),
    'short_description_maximum_length' => env('GUILDS_WARS_GUILDS_SUMMARY_MAX_LENGTH', 38),
    'description_maximum_length' => env('GUILDS_WARS_GUILDS_DESCRIPTION_MAX_LENGTH', 5000),
    'maximum_members' => env('GUILDS_WARS_GUILDS_MAX_MEMBERS', 250),
    'invitation_days' => DurationEnvironment::read('GUILDS_WARS_GUILDS_INVITATION_TTL_TIME', 7),
    'requests_per_hour' => env('GUILDS_WARS_ADVANCED_GUILD_REQUESTS_PER_HOUR', 20),
    'creation_requests_per_hour' => env('GUILDS_WARS_ADVANCED_GUILD_CREATION_REQUESTS_PER_HOUR', 3),
    'avatar_size' => env('GUILDS_WARS_GUILDS_AVATAR_EDGE_PX', 128),
    'avatar_max_bytes' => SizeEnvironment::read('GUILDS_WARS_GUILDS_AVATAR_MAX_SIZE'),
];
