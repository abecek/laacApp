<?php

declare(strict_types=1);

return [
    ['Game Accounts & Characters', 'Game accounts', [
        'GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN' => [
            'game-account.block_unverified_login', 'Block unverified game login', 'Require email verification before a supported integration activates new engine credentials.',
            false, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Disabling this allows game login before the linked portal email address is verified.',
        ],
    ]],
    ['Game Accounts & Characters', 'Account recovery', [
        'GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_DELIVERY_ENABLED' => [
            'game-account.reconstruction.enabled', 'Send game account recovery links', 'Allow the job to send recovery links to audited imported accounts.',
            false, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Disabling delivery prevents queued game account recovery links from being sent.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_DELIVERY_SCHEDULE' => [
            'game-account.reconstruction.schedule', 'Recovery link schedule', 'Five-part cron expression for sending pending account recovery links.',
            '*/15 * * * *', 'type' => 'cron',
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_DELIVERY_ENABLED',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_TTL_TIME' => [
            'game-account.reconstruction.token_ttl_hours', 'Game account recovery link validity', 'Lifetime of newly generated engine account recovery links.',
            72, 'type' => 'duration', 'unit' => 'h', 'minimum' => 1, 'maximum' => 8760,
            'impact' => 'Longer validity extends the period in which a leaked game account recovery link could be '
                .'used.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_DELIVERY_BATCH_SIZE' => [
            'game-account.reconstruction.send_batch_size', 'Recovery link delivery batch size',
            'Maximum reconstruction links to send per run.',
            50,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_DELIVERY_ENABLED',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_MAX_SEND_ATTEMPTS' => [
            'game-account.reconstruction.max_send_attempts', 'Recovery link delivery attempts',
            'Maximum attempts per reconstruction link.',
            3,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 20,
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_DELIVERY_ENABLED',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONSTRUCTION_IMPORT_BATCH_SIZE' => [
            'game-account.reconstruction.import_batch_size', 'Reconstruction import batch size',
            'Default number of candidate records read per manual import batch.',
            500, 'type' => 'integer', 'minimum' => 1, 'maximum' => 10000,
        ],
    ]],
    ['Game Accounts & Characters', 'Account reconciliation', [
        'GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECONCILIATION_ENABLED' => [
            'game-account.reconciliation.enabled', 'Game account reconciliation',
            'Process account operations that await source confirmation.',
            false, 'type' => 'boolean',
            'impact' => 'Disabling reconciliation can leave pending game account operations unresolved.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONCILIATION_SCHEDULE' => [
            'game-account.reconciliation.schedule', 'Game account reconciliation schedule',
            'Run account reconciliation on this schedule.',
            '*/10 * * * *',
            'type' => 'cron',
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECONCILIATION_ENABLED',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONCILIATION_BATCH_SIZE' => [
            'game-account.reconciliation.batch_size', 'Game account reconciliation batch size',
            'Maximum account operations per reconciliation pass.',
            100,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECONCILIATION_ENABLED',
        ],
    ]],
    ['Game Accounts & Characters', 'Character creation and deletion', [
        'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_CREATION_ENABLED' => [
            'game-character-creation.enabled', 'Character creation', 'Offer character creation when the configured game driver supports it.',
            false, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Changing this controls whether players can create new characters in the game.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_MAX_CHARACTERS_PER_ACCOUNT' => [
            'game-character-creation.maximum_per_account', 'Characters per account', 'Maximum number of characters a player may create on one game account.',
            10, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MIN_LETTERS' => [
            'game-character-creation.name_minimum_letters', 'Minimum name letters', 'Minimum letters required in a new character name.',
            4, 'type' => 'integer', 'minimum' => 1, 'maximum' => 29,
        ],
        'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MAX_LENGTH' => [
            'game-character-creation.name_maximum_length', 'Maximum name length', 'Maximum full length of a new name, including spaces.',
            29, 'type' => 'integer', 'minimum' => 1, 'maximum' => 64,
        ],
        'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_RESERVED_FRAGMENTS' => [
            'game-character-creation.name_forbidden_fragments', 'Reserved name fragments', 'Comma-separated name fragments that cannot appear in a new character name.',
            ['cm', 'gm', 'god', 'gamemaster', 'tutor', 'admin'], 'type' => 'list',
        ],
        'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_ENABLED' => [
            'game-character-deletion.enabled', 'Character deletion requests', 'Allow eligible players to request removal of a character.',
            true, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Enabling this lets players request deletion of their game characters.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_DELAY_TIME' => [
            'game-character-deletion.delay_hours', 'Character deletion delay', 'Time allowed to cancel a newly requested deletion.',
            168, 'type' => 'duration', 'unit' => 'h', 'minimum' => 1, 'maximum' => 8760,
        ],
    ]],
    ['Game Accounts & Characters', 'Profile images', [
        'GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_ENABLED' => [
            'character-images.enabled', 'Character profile images', 'Allow players to upload character avatars and profile backgrounds.',
            true, 'type' => 'boolean',
        ],
        'GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_AVATAR_EDGE_PX' => [
            'character-images.avatar_size', 'Avatar edge length (px)', 'Required width and height of a new square avatar.',
            64, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1024,
        ],
        'GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_AVATAR_MAX_SIZE' => [
            'character-images.avatar_max_bytes', 'Avatar size limit', 'Maximum file size of a new avatar.',
            262_144, 'type' => 'size', 'minimum' => 1_024, 'maximum' => 10_485_760,
        ],
        'GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_BACKGROUND_MAX_WIDTH_PX' => [
            'character-images.background_width', 'Background width limit (px)', 'Maximum width of a new character background.',
            326, 'type' => 'integer', 'minimum' => 1, 'maximum' => 4096,
        ],
        'GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_BACKGROUND_MAX_HEIGHT_PX' => [
            'character-images.background_height', 'Background height limit (px)', 'Maximum height of a new character background.',
            150, 'type' => 'integer', 'minimum' => 1, 'maximum' => 4096,
        ],
        'GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_BACKGROUND_MAX_SIZE' => [
            'character-images.background_max_bytes', 'Background size limit', 'Maximum file size of a new background.',
            1_048_576, 'type' => 'size', 'minimum' => 1_024, 'maximum' => 10_485_760,
        ],
        'GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_ALLOWED_FORMATS' => [
            'character-images.allowed_formats', 'Allowed profile image formats', 'Choose the image formats accepted for new uploads.',
            'png,jpeg,webp', 'type' => 'csv', 'choices' => ['png', 'jpeg', 'webp'],
            'multiSelect' => true,
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_PROFILE_IMAGE_UPLOADS_PER_MINUTE' => [
            'character-images.requests_per_minute', 'Image uploads per minute', 'Limit player character image upload requests per minute.',
            10, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
    ]],
    ['Game World', 'World and driver', [
        'GAME_WORLD_PUBLIC_CHARACTER_INFO_WORLD_NAME' => [
            'game-worlds.name', 'Public world name', 'Display name of the game world used in the public portal.',
            'Primary', 'type' => 'required_text',
        ],
    ]],
    ['Game World', 'Public character information', [
        'GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_OUTFITS' => [
            'game-characters.profile.show_outfit', 'Show character outfits', 'Display outfits on public character profiles.',
            false, 'type' => 'boolean',
        ],
        'GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_EQUIPMENT' => [
            'game-characters.profile.show_equipment', 'Show character equipment', 'Display supported equipment in public character profiles.',
            false, 'type' => 'boolean',
        ],
        'GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_SUSPENSION_BADGE' => [
            'game-account-bans.public_badge', 'Show suspension badge', 'Expose an active game-account suspension badge in the public portal.',
            true, 'type' => 'boolean',
        ],
        'GAME_WORLD_PUBLIC_CHARACTER_INFO_PROFILE_RATE_LIMIT_ENABLED' => [
            'game-characters.profile.rate_limit_enabled', 'Limit public profile requests', 'Apply request throttling to public character profiles.',
            true, 'type' => 'boolean',
        ],
        'GAME_WORLD_ADVANCED_PROFILE_REQUESTS_PER_MINUTE' => [
            'game-characters.profile.rate_limit_per_minute', 'Profile requests per minute', 'Maximum character profile requests per minute.',
            60, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
        'GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_MIN_LENGTH' => [
            'game-characters.search.minimum_length', 'Minimum character search length', 'Shortest query allowed in the character search form.',
            2, 'type' => 'integer', 'minimum' => 1, 'maximum' => 64,
        ],
        'GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_MAX_LENGTH' => [
            'game-characters.search.maximum_length', 'Maximum character search length', 'Longest query allowed in the character search form.',
            64, 'type' => 'integer', 'minimum' => 1, 'maximum' => 64,
        ],
        'GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_RESULTS_PER_PAGE' => [
            'game-characters.search.results_per_page', 'Character search results per page', 'Number of matches shown on each results page.',
            20, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'GAME_WORLD_ADVANCED_GUEST_SEARCHES_PER_WINDOW' => [
            'game-characters.search.guest_rate_limit', 'Guest searches per window', 'Maximum guest searches within the configured time window.',
            60, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
        'GAME_WORLD_ADVANCED_PLAYER_SEARCHES_PER_WINDOW' => [
            'game-characters.search.authenticated_rate_limit', 'Player searches per window', 'Maximum signed-in searches within the configured time window.',
            120, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
        'GAME_WORLD_ADVANCED_SEARCH_RATE_LIMIT_WINDOW_TIME' => [
            'game-characters.search.rate_limit_decay_seconds', 'Search rate-limit window', 'Time before a character search quota resets.',
            60, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 3600,
        ],
        'GAME_WORLD_PUBLIC_CHARACTER_INFO_PROFILE_DEATHS_LIMIT' => [
            'game-deaths.profile_limit', 'Deaths per character profile', 'Maximum recent deaths shown on a public character profile.',
            8, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
    ]],
    ['Game World', 'Online players, highscores and deaths', [
        'GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_ONLINE_PER_PAGE' => [
            'game-online.results_per_page', 'Online players per page', 'Default length of the public online players list.',
            50, 'type' => 'choice', 'choices' => [25, 50, 100],
        ],
        'GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_ONLINE_CHART_ENABLED' => [
            'game-online.chart_enabled', 'Online players chart', 'Display the online players history chart.',
            false, 'type' => 'boolean',
        ],
        'GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_HIGHSCORES_PER_PAGE' => [
            'game-characters.highscores.default_results_per_page', 'Highscores per page', 'Default length of each public highscore page.',
            50, 'type' => 'choice', 'choices' => [25, 50, 100],
        ],
        'GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_HIGHSCORES_MAX_RESULTS' => [
            'game-highscores.maximum_results', 'Maximum highscore results', 'Maximum number of characters included in a public ranking.',
            200, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
        ],
    ]],
    ['Game World', 'Synchronization', [
        'GAME_WORLD_ADVANCED_CHARACTER_FULL_SYNC_ENABLED' => [
            'game-driver.sync.characters.bulk.enabled', 'Full character synchronization', 'Allow the scheduler to refresh the full character snapshot.',
            false, 'type' => 'boolean',
        ],
        'GAME_WORLD_ADVANCED_CHARACTER_FULL_SYNC_SCHEDULE' => [
            'game-driver.sync.characters.bulk.schedule', 'Full character sync schedule', 'Five-part cron expression for full character snapshot refreshes.',
            '0 * * * *', 'type' => 'cron',
            'dependsOn' => 'GAME_WORLD_ADVANCED_CHARACTER_FULL_SYNC_ENABLED',
        ],
        'GAME_WORLD_ADVANCED_CHARACTER_DELTA_SYNC_ENABLED' => [
            'game-driver.sync.characters.delta.enabled', 'Incremental character synchronization', 'Allow supported drivers to refresh changed characters between full snapshots.',
            false, 'type' => 'boolean',
        ],
        'GAME_WORLD_ADVANCED_CHARACTER_DELTA_SYNC_SCHEDULE' => [
            'game-driver.sync.characters.delta.schedule', 'Incremental character sync schedule', 'Five-part cron expression for incremental character refreshes.',
            '*/5 * * * *', 'type' => 'cron',
            'dependsOn' => 'GAME_WORLD_ADVANCED_CHARACTER_DELTA_SYNC_ENABLED',
        ],
        'GAME_WORLD_ADVANCED_ONLINE_SYNC_ENABLED' => [
            'game-driver.sync.online.enabled', 'Online player synchronization', 'Refresh the online player snapshot from the game server.',
            false, 'type' => 'boolean',
        ],
        'GAME_WORLD_ADVANCED_ONLINE_SYNC_SCHEDULE' => [
            'game-driver.sync.online.schedule', 'Online player sync schedule', 'Five-part cron expression for refreshing online players.',
            '* * * * *', 'type' => 'cron', 'dependsOn' => 'GAME_WORLD_ADVANCED_ONLINE_SYNC_ENABLED',
        ],
        'GAME_WORLD_ADVANCED_MAXIMUM_ONLINE_CHARACTERS' => [
            'game-online.maximum_characters', 'Online player snapshot limit',
            'Maximum characters accepted in an online-player snapshot.',
            50000, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
        ],
        'GAME_WORLD_ADVANCED_ONLINE_SNAPSHOT_MAX_AGE_TIME' => [
            'game-online.stale_after_seconds', 'Online snapshot freshness', 'Age after which an online snapshot is shown as stale.',
            180, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
        ],
        'GAME_WORLD_ADVANCED_DEATHS_SYNC_ENABLED' => [
            'game-deaths.sync_enabled', 'Death synchronization', 'Refresh the public death snapshot from the game server.',
            true, 'type' => 'boolean',
        ],
        'GAME_WORLD_ADVANCED_DEATHS_SYNC_SCHEDULE' => [
            'game-deaths.sync_schedule', 'Death sync schedule', 'Five-part cron expression for refreshing recent deaths.',
            '*/5 * * * *', 'type' => 'cron',
            'dependsOn' => 'GAME_WORLD_ADVANCED_DEATHS_SYNC_ENABLED',
        ],
        'GAME_WORLD_ADVANCED_DEATHS_SNAPSHOT_LIMIT' => [
            'game-deaths.snapshot_limit', 'Recent deaths snapshot limit',
            'Maximum recent deaths fetched from the active game world.',
            1000, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
        ],
        'GAME_WORLD_ADVANCED_SYNC_BATCH_SIZE' => [
            'game-driver.sync.batch_size', 'Game synchronization batch size',
            'Number of source records read or published in a synchronization batch.',
            500, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
        ],
    ]],
];
