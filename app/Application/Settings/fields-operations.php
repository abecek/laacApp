<?php

declare(strict_types=1);

return [
    ['Game Accounts & Characters', 'Moderation', [
        'GAME_ACCOUNTS_CHARACTERS_MODERATION_CHARACTER_KICK_ENABLED' => [
            'game-bridge.character_kick_enabled', 'Character kick',
            'Allow authorized administrators to disconnect a character.',
            true,
            'type' => 'boolean',
            'permission' => 'settings.moderation',
            'requirementsWhen' => true,
            'bridgeOperations' => ['character.kick.v1'],
            'impact' => 'Enabling this lets authorized moderators disconnect online players from the game.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_CHARACTER_KICK_TTL_TIME' => [
            'game-bridge.character_kick_ttl_seconds', 'Character kick lifetime',
            'Time TFS has to accept a kick command.',
            30,
            'type' => 'duration', 'unit' => 's', 'minimum' => 10, 'maximum' => 60,
            'permission' => 'settings.moderation',
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_MODERATION_CHARACTER_KICK_ENABLED',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_CHARACTER_KICK_REQUESTS_PER_MINUTE' => [
            'game-bridge.character_kick_requests_per_minute', 'Character kick requests per minute',
            'Maximum kick attempts per administrator per minute.',
            10,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 60,
            'permission' => 'settings.moderation',
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_MODERATION_CHARACTER_KICK_ENABLED',
        ],
        'GAME_ACCOUNTS_CHARACTERS_MODERATION_CHARACTER_TELEPORT_ENABLED' => [
            'game-bridge.character_teleport_enabled', 'Temple teleport',
            'Allow authorized administrators to teleport a character to the temple.',
            false,
            'type' => 'boolean',
            'permission' => 'settings.moderation',
            'requirementsWhen' => true,
            'bridgeOperations' => ['character.teleport.temple.v1'],
            'impact' => 'Enabling this lets authorized moderators change a character position by sending it to the '
                .'temple.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_MODERATION_NAME_STRIKE_ENABLED' => [
            'game-bridge.character_name_strike_enabled', 'Name strike',
            'Allow an administrator to require a character name change.',
            false,
            'type' => 'boolean',
            'permission' => 'settings.moderation',
            'requirementsWhen' => true,
            'bridgeOperations' => ['character.login.restrict.v1', 'character.rename.v1'],
            'impact' => 'Enabling this lets authorized moderators require a character rename.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_MODERATION_NAME_STRIKE_KICK_ENABLED' => [
            'game-bridge.kick_on_name_strike', 'Kick on name strike',
            'Disconnect a character after TFS confirms the name strike.',
            false,
            'type' => 'boolean',
            'permission' => 'settings.moderation',
            'requirementsWhen' => true,
            'requires' => [
                'GAME_ACCOUNTS_CHARACTERS_MODERATION_NAME_STRIKE_ENABLED' => true,
                'GAME_ACCOUNTS_CHARACTERS_MODERATION_CHARACTER_KICK_ENABLED' => true,
            ],
            'impact' => 'A name strike can immediately disconnect an online character when this is enabled.',
        ],
    ]],
    ['Game Accounts & Characters', 'Bans', [
        'GAME_ACCOUNTS_CHARACTERS_BANS_MODE' => [
            'game-account-bans.access_mode', 'Game ban access',
            'Allow authorized administrators to issue and lift game bans.',
            'read_write',
            'type' => 'choice',
            'choices' => ['read', 'read_write'],
            'choiceLabels' => ['read' => 'Read only', 'read_write' => 'Read and write'],
            'confirm' => true,
            'permission' => 'settings.moderation',
            'requirementsWhen' => 'read_write',
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_BANS_SYNC_ENABLED',
            'requiresDeployment' => [
                'game-account-bans.moderator_character_id' => 'Configure the ban moderator character in .env.',
            ],
            'impact' => 'Read and write allows authorized moderators to issue and lift bans on linked game accounts.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_BANS_SYNC_ENABLED' => [
            'game-account-bans.sync_enabled', 'Game ban synchronization',
            'Refresh game bans and ban history from TFS.',
            true, 'type' => 'boolean', 'permission' => 'settings.moderation',
            'impact' => 'Disabling synchronization stops updates to the local view of TFS bans and can block ban '
                .'writes.',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_SYNC_SCHEDULE' => [
            'game-account-bans.schedule', 'Game ban synchronization schedule',
            'Run the game ban snapshot on this schedule.',
            '*/5 * * * *',
            'type' => 'cron',
            'permission' => 'settings.moderation',
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_BANS_SYNC_ENABLED',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_MAXIMUM_ROWS' => [
            'game-account-bans.maximum_rows', 'Game ban snapshot limit',
            'Maximum game bans accepted in a complete snapshot.',
            10000,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
            'permission' => 'settings.moderation',
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_BANS_SYNC_ENABLED',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_HISTORY_MAXIMUM_ROWS' => [
            'game-account-bans.history_maximum_rows', 'Game ban history snapshot limit',
            'Maximum game ban history rows accepted in a complete snapshot.',
            10000,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
            'permission' => 'settings.moderation',
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_BANS_SYNC_ENABLED',
        ],
        'GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_STALE_AFTER_TIME' => [
            'game-account-bans.stale_after_seconds', 'Game ban snapshot lifetime',
            'Time before the last game ban snapshot is treated as stale.',
            900,
            'type' => 'duration', 'unit' => 's', 'minimum' => 60, 'maximum' => 31536000,
            'permission' => 'settings.moderation',
            'dependsOn' => 'GAME_ACCOUNTS_CHARACTERS_BANS_SYNC_ENABLED',
        ],
    ]],
    ['Player Accounts', 'Security', [
        'PLAYER_ACCOUNTS_SECURITY_REPORT_HOLD_ENABLED' => [
            'game-bridge.security_report_hold_enabled', 'Hold account after a security report',
            'Restrict access after a verified report. Linked accounts require TFS support to apply and release a hold.',
            false,
            'type' => 'boolean',
            'permission' => 'settings.moderation',
            'confirm' => true,
            'requirementsWhen' => true,
            'bridgeOperations' => ['character.login.restrict.v1', 'character.login.release.v1'],
            'impact' => 'A security report can place an account on hold and block game access pending review.',
        ],
    ]],
    ['Admin Security', 'Login history', [
        'ADMIN_SECURITY_LOGIN_HISTORY_CLEANUP_ENABLED' => [
            'accounts.admin_login_history.cleanup_enabled', 'Admin login history cleanup',
            'Allow the scheduler to remove expired admin login events.',
            true, 'type' => 'boolean', 'confirm' => true, 'permission' => 'settings.admin_history',
            'impact' => 'Enabling cleanup permanently deletes admin login records older than the configured '
                .'retention.',
        ],
        'ADMIN_SECURITY_LOGIN_HISTORY_RETENTION_TIME' => [
            'accounts.admin_login_history.retention_days', 'Admin login history retention',
            'Age above which admin login events can be permanently removed.',
            30,
            'type' => 'duration', 'unit' => 'd', 'minimum' => 1, 'maximum' => 3650,
            'confirm' => true,
            'dependsOn' => 'ADMIN_SECURITY_LOGIN_HISTORY_CLEANUP_ENABLED',
            'permission' => 'settings.admin_history',
            'impact' => 'Shorter retention can permanently remove older admin login history.',
        ],
        'ADMIN_SECURITY_ADVANCED_LOGIN_HISTORY_CLEANUP_SCHEDULE' => [
            'accounts.admin_login_history.cleanup_schedule', 'Admin login history cleanup schedule',
            'Run admin login history cleanup on this schedule.',
            '30 3 * * *',
            'type' => 'cron',
            'dependsOn' => 'ADMIN_SECURITY_LOGIN_HISTORY_CLEANUP_ENABLED',
            'permission' => 'settings.admin_history',
        ],
        'ADMIN_SECURITY_ADVANCED_LOGIN_HISTORY_CLEANUP_BATCH_SIZE' => [
            'accounts.admin_login_history.cleanup_batch_size', 'Admin login history cleanup batch size',
            'Maximum admin login events removed per cleanup run.',
            1000,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 10000,
            'dependsOn' => 'ADMIN_SECURITY_LOGIN_HISTORY_CLEANUP_ENABLED',
            'permission' => 'settings.admin_history',
        ],
    ]],
    ['Houses', 'Catalog', [
        'HOUSES_CATALOG_MODE' => [
            'game-houses.mode', 'House access',
            'Control whether players can start new house auctions or sales.',
            'read',
            'type' => 'choice',
            'choices' => ['read', 'read_write'],
            'choiceLabels' => ['read' => 'Read only', 'read_write' => 'Read and write'],
            'confirm' => true,
            'requirementsWhen' => 'read_write',
            'bridgeOperations' => [
                'house.reserve.v1', 'house.purchase.v1', 'house.release.v1',
                'house.sale.reserve.v1', 'house.sale.settle.v1',
            ],
            'impact' => 'Read and write enables eligible auctions and sales that can move funds and transfer '
                .'house ownership.',
        ],
    ]],
    ['Guilds & Wars', 'Lifecycle and notices', [
        'GUILDS_WARS_LIFECYCLE_NOTICES_AUTOMATION_ENABLED' => [
            'game-guilds.lifecycle_enabled', 'Guild lifecycle automation',
            'Automatically start succession cases for permanently banned guild leaders.',
            true,
            'type' => 'boolean',
            'requirementsWhen' => true,
            'requires' => ['GUILDS_WARS_GUILDS_MODE' => 'read_write'],
            'impact' => 'Disabling automation can leave pending guild lifecycle operations unprocessed.',
        ],
    ]],
    ['Support', 'Automation', [
        'SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_BATCH_SIZE' => [
            'support.operations.auto_close_resolved.batch_size', 'Resolved ticket auto-close batch size',
            'Maximum resolved tickets closed per automation run.',
            100,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
            'dependsOn' => 'SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_ENABLED',
        ],
    ]],
    ['Support', 'Attachment retention', [
        'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_BATCH_SIZE' => [
            'support.attachments.retention.batch_size', 'Attachment retention batch size',
            'Maximum old attachments handled per retention run.',
            100,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
            'dependsOn' => 'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_ENABLED',
        ],
    ]],
    ['Integrations', 'Game bridge', [
        'INTEGRATIONS_GAME_BRIDGE_METRICS_ENABLED' => [
            'game-bridge-metrics.enabled', 'Collect game bridge metrics',
            'Record a history of health and performance samples from the bridge.',
            true, 'type' => 'boolean',
        ],
        'INTEGRATIONS_GAME_BRIDGE_METRICS_RETENTION_TIME' => [
            'game-bridge-metrics.retention_days', 'Game bridge metrics retention',
            'Age above which recorded bridge metrics are removed.',
            7, 'type' => 'duration', 'unit' => 'd', 'minimum' => 1, 'maximum' => 3650, 'confirm' => true,
        ],
        'INTEGRATIONS_ADVANCED_BRIDGE_METRICS_SCHEDULE' => [
            'game-bridge-metrics.schedule', 'Game bridge metrics schedule',
            'Collect bridge metrics on this schedule.',
            '* * * * *',
            'type' => 'cron',
            'dependsOn' => 'INTEGRATIONS_GAME_BRIDGE_METRICS_ENABLED',
        ],
    ], [
        'requiresSecrets' => true,
    ]],
    ['Integrations', 'Turnstile', [
        'INTEGRATIONS_TURNSTILE_CONNECT_TIMEOUT_TIME' => [
            'human-challenge.turnstile.connect_timeout_seconds', 'Turnstile connection timeout',
            'Maximum time to open the Turnstile verification connection.',
            2,
            'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 10,
            'requires' => ['INTEGRATIONS_TURNSTILE_PROVIDER' => 'turnstile'],
        ],
        'INTEGRATIONS_TURNSTILE_TIMEOUT_TIME' => [
            'human-challenge.turnstile.timeout_seconds', 'Turnstile verification timeout',
            'Maximum time for the full Turnstile verification request.',
            5,
            'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 15,
            'requires' => ['INTEGRATIONS_TURNSTILE_PROVIDER' => 'turnstile'],
        ],
    ], [
        'requiresSecrets' => true,
    ]],
];
