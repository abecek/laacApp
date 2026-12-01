<?php

declare(strict_types=1);

return [
    ['Guilds & Wars', 'Guilds', [
        'GUILDS_WARS_GUILDS_PUBLIC_ENABLED' => [
            'game-guilds.enabled', 'Public guilds', 'Show guild pages and navigation on the public portal.',
            true, 'type' => 'boolean',
        ],
        'GUILDS_WARS_GUILDS_MODE' => [
            'game-guilds.mode', 'Guild access',
            'Control whether players can create and manage guilds.',
            'read_write',
            'type' => 'choice',
            'choices' => ['read', 'read_write'],
            'choiceLabels' => ['read' => 'Read only', 'read_write' => 'Read and write'],
            'confirm' => true,
            'requirementsWhen' => 'read_write',
            'dependsOn' => 'GUILDS_WARS_GUILDS_PUBLIC_ENABLED',
            'impact' => 'Read and write enables eligible guild management operations that can change the live game '
                .'state.',
        ],
        'GUILDS_WARS_ADVANCED_GUILD_WRITE_BACKEND' => [
            'game-guilds.write_backend', 'Guild write backend',
            'Choose the game server protocol for new guild operations. Legacy actions may require offline characters.',
            'bridge',
            'type' => 'choice',
            'choices' => ['bridge', 'legacy'],
            'choiceLabels' => ['bridge' => 'TFS Bridge', 'legacy' => 'Legacy / offline'],
            'confirm' => true,
            'requirementsWhen' => 'bridge',
            'bridgeOperations' => ['guild.create.v1'],
            'impact' => 'The selected backend controls how guild changes reach TFS. A mismatch can prevent updates.',
        ],
        'GUILDS_WARS_GUILDS_CREATION_ENABLED' => [
            'game-guilds.creation_enabled', 'Guild creation', 'Allow eligible players to create guilds when supported by the game integration.',
            true, 'type' => 'boolean', 'dependsOn' => 'GUILDS_WARS_GUILDS_PUBLIC_ENABLED',
            'requires' => ['GUILDS_WARS_GUILDS_MODE' => 'read_write'], 'requirementsWhen' => true,
        ],
        'GUILDS_WARS_GUILDS_MANAGEMENT_ENABLED' => [
            'game-guilds.management_enabled', 'Guild management', 'Enable public guild management features for eligible players.',
            true, 'type' => 'boolean', 'dependsOn' => 'GUILDS_WARS_GUILDS_PUBLIC_ENABLED',
            'requires' => ['GUILDS_WARS_GUILDS_MODE' => 'read_write'], 'requirementsWhen' => true,
        ],
        'GUILDS_WARS_GUILDS_CREATION_MIN_LEVEL' => [
            'game-guilds.minimum_level', 'Guild creation minimum level', 'Minimum game character level for founding a guild.',
            20, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
        ],
        'GUILDS_WARS_GUILDS_CREATION_PREMIUM_REQUIRED' => [
            'game-guilds.premium_required', 'Premium required to found guilds', 'Require a premium game account for founding a guild.',
            false, 'type' => 'boolean',
        ],
        'GUILDS_WARS_GUILDS_CREATION_MIN_CHARACTER_AGE_TIME' => [
            'game-guilds.minimum_character_age_days', 'Minimum character age', 'Minimum character age for founding a guild. 0 disables the restriction.',
            0, 'type' => 'duration', 'unit' => 'd', 'minimum' => 0, 'maximum' => 3650,
        ],
        'GUILDS_WARS_GUILDS_MAX_LED_PER_ACCOUNT' => [
            'game-guilds.maximum_led_per_account', 'Led guilds per account', 'Maximum number of guilds one game account may lead.',
            1, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'GUILDS_WARS_GUILDS_CREATION_COOLDOWN_TIME' => [
            'game-guilds.creation_cooldown_hours', 'Guild creation cooldown', 'Minimum interval between guild creations on the same account.',
            24, 'type' => 'duration', 'unit' => 'h', 'minimum' => 0, 'maximum' => 8760,
        ],
        'GUILDS_WARS_GUILDS_NAME_MIN_LENGTH' => [
            'game-guilds.name_minimum_length', 'Minimum guild name length', 'Minimum length of a new guild name.',
            4, 'type' => 'integer', 'minimum' => 1, 'maximum' => 29,
        ],
        'GUILDS_WARS_GUILDS_NAME_MAX_LENGTH' => [
            'game-guilds.name_maximum_length', 'Maximum guild name length', 'Maximum length of a new guild name.',
            29, 'type' => 'integer', 'minimum' => 1, 'maximum' => 64,
        ],
        'GUILDS_WARS_GUILDS_NAME_RESERVED_FRAGMENTS' => [
            'game-guilds.name_forbidden_fragments', 'Reserved guild name fragments', 'Comma-separated fragments disallowed in new guild names.',
            '', 'type' => 'csv',
        ],
        'GUILDS_WARS_GUILDS_SUMMARY_MAX_LENGTH' => [
            'game-guilds.short_description_maximum_length', 'Guild summary length', 'Maximum characters allowed in a short guild description.',
            38, 'type' => 'integer', 'minimum' => 1, 'maximum' => 255,
        ],
        'GUILDS_WARS_GUILDS_DESCRIPTION_MAX_LENGTH' => [
            'game-guilds.description_maximum_length', 'Guild description length', 'Maximum length of a guild description.',
            5000, 'type' => 'integer', 'minimum' => 1, 'maximum' => 20000,
        ],
        'GUILDS_WARS_GUILDS_MAX_MEMBERS' => [
            'game-guilds.maximum_members', 'Guild membership limit', 'Maximum members allowed in each guild.',
            250, 'type' => 'integer', 'minimum' => 1, 'maximum' => 10000,
        ],
        'GUILDS_WARS_GUILDS_INVITATION_TTL_TIME' => [
            'game-guilds.invitation_days', 'Invitation validity', 'Lifetime of newly issued guild invitations.',
            7, 'type' => 'duration', 'unit' => 'd', 'minimum' => 1, 'maximum' => 365,
        ],
        'GUILDS_WARS_GUILDS_AVATAR_EDGE_PX' => [
            'game-guilds.avatar_size', 'Guild avatar edge length (px)', 'Required width and height of a new guild avatar.',
            128, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1024,
        ],
        'GUILDS_WARS_GUILDS_AVATAR_MAX_SIZE' => [
            'game-guilds.avatar_max_bytes', 'Guild avatar size limit', 'Maximum file size of a new guild avatar.',
            262_144, 'type' => 'size', 'minimum' => 1_024, 'maximum' => 2_097_152,
        ],
    ]],
    ['Guilds & Wars', 'Guild action limits', [
        'GUILDS_WARS_ADVANCED_GUILD_REQUESTS_PER_HOUR' => [
            'game-guilds.requests_per_hour', 'Guild requests per hour', 'Maximum guild requests allowed in one hour.',
            20, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
        'GUILDS_WARS_ADVANCED_GUILD_CREATION_REQUESTS_PER_HOUR' => [
            'game-guilds.creation_requests_per_hour', 'Guild creation requests per hour', 'Maximum guild creation requests allowed in one hour.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'GUILDS_WARS_ADVANCED_ACCOUNT_BURST' => [
            'game-guilds.account_burst', 'Guild action burst per account',
            'Maximum guild action attempts per account in ten seconds.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
        'GUILDS_WARS_ADVANCED_GUILD_BURST' => [
            'game-guilds.guild_burst', 'Guild action burst per guild',
            'Maximum action attempts per guild in ten seconds.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
        'GUILDS_WARS_ADVANCED_ADMIN_BURST' => [
            'game-guilds.admin_burst', 'Guild action burst per admin',
            'Maximum guild action attempts per administrator in ten seconds.',
            10, 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
        ],
    ]],
    ['Guilds & Wars', 'Lifecycle and notices', [
        'GUILDS_WARS_LIFECYCLE_NOTICES_RENAME_ENABLED' => [
            'game-guilds.rename_enabled', 'Guild renaming', 'Offer guild renaming on supported game integrations.',
            true, 'type' => 'boolean',
        ],
        'GUILDS_WARS_LIFECYCLE_NOTICES_RENAME_COOLDOWN_TIME' => [
            'game-guilds.rename_cooldown_days', 'Guild rename cooldown', 'Minimum time after a rename before a new rename is allowed.',
            30, 'type' => 'duration', 'unit' => 'd', 'minimum' => 0, 'maximum' => 3650,
            'dependsOn' => 'GUILDS_WARS_LIFECYCLE_NOTICES_RENAME_ENABLED',
        ],
        'GUILDS_WARS_LIFECYCLE_NOTICES_DISSOLUTION_DELAY_TIME' => [
            'game-guilds.deletion_delay_hours', 'Guild dissolution delay', 'Time before a new dissolution request becomes due.',
            72, 'type' => 'duration', 'unit' => 'h', 'minimum' => 1, 'maximum' => 8760,
        ],
        'GUILDS_WARS_LIFECYCLE_NOTICES_NAME_STRIKE_MAIL_ENABLED' => [
            'game-guilds.name_strike_mail_enabled', 'Guild rename notices', 'Email a verified guild leader when an admin requires a name change.',
            true, 'type' => 'boolean',
        ],
        'GUILDS_WARS_ADVANCED_NOTIFICATION_BACKLOG' => [
            'game-guilds.notification_backlog', 'Guild notification backlog',
            'Maximum unissued notices retained per guild.',
            100, 'type' => 'integer', 'minimum' => 1, 'maximum' => 10000,
        ],
    ]],
    ['Guilds & Wars', 'Wars', [
        'GUILDS_WARS_WARS_ENABLED' => [
            'game-guilds.wars_enabled', 'Guild wars', 'Show the public guild war feature when guilds are enabled.',
            true, 'type' => 'boolean', 'dependsOn' => 'GUILDS_WARS_GUILDS_PUBLIC_ENABLED',
        ],
        'GUILDS_WARS_WARS_MODE' => [
            'game-guilds.wars_mode', 'Guild war access',
            'Control whether guild leaders can propose and start new wars.',
            'read',
            'type' => 'choice',
            'choices' => ['read', 'read_write'],
            'choiceLabels' => ['read' => 'Read only', 'read_write' => 'Read and write'],
            'confirm' => true,
            'requirementsWhen' => 'read_write',
            'dependsOn' => 'GUILDS_WARS_WARS_ENABLED',
            'bridgeOperations' => ['guild.war.start.v1', 'guild.war.end.v1'],
            'impact' => 'Read and write enables eligible guild war operations that can change the live game state.',
        ],
        'GUILDS_WARS_WARS_ALLOWED_DURATIONS_TIME' => [
            'game-guild-wars.duration_days', 'Allowed war durations (days)', 'Comma-separated whole-day choices available to newly declared wars.',
            '3,7,14,30', 'type' => 'duration_list', 'unit' => 'd', 'minimum' => 1, 'maximum' => 365,
        ],
        'GUILDS_WARS_WARS_ALLOWED_FRAG_LIMITS' => [
            'game-guild-wars.frag_limits', 'Allowed frag limits', 'Comma-separated frag limits available to newly declared wars.',
            '25,50,100,200,500', 'type' => 'integer_list', 'minimum' => 1, 'maximum' => 100000,
        ],
        'GUILDS_WARS_WARS_DEFAULT_DURATION_TIME' => [
            'game-guild-wars.default_duration_days', 'Default war duration', 'Default selected duration for new wars. Must match one of the allowed options.',
            7, 'type' => 'duration', 'unit' => 'd', 'minimum' => 1, 'maximum' => 365,
            'optionsSource' => 'setting-list',
            'optionsFrom' => 'GUILDS_WARS_WARS_ALLOWED_DURATIONS_TIME',
        ],
        'GUILDS_WARS_WARS_DEFAULT_FRAG_LIMIT' => [
            'game-guild-wars.default_frag_limit', 'Default frag limit', 'Default selected frag limit for new wars. Must match one of the allowed options.',
            100, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
            'optionsSource' => 'setting-list',
            'optionsFrom' => 'GUILDS_WARS_WARS_ALLOWED_FRAG_LIMITS',
        ],
        'GUILDS_WARS_WARS_PROPOSAL_TTL_TIME' => [
            'game-guild-wars.proposal_ttl_hours', 'War proposal validity', 'Time to respond to a new war proposal.',
            72, 'type' => 'duration', 'unit' => 'h', 'minimum' => 1, 'maximum' => 8760,
        ],
        'GUILDS_WARS_WARS_PEACE_PROPOSAL_TTL_TIME' => [
            'game-guild-wars.peace_ttl_hours', 'Peace proposal validity', 'Time to respond to a new peace offer.',
            24, 'type' => 'duration', 'unit' => 'h', 'minimum' => 1, 'maximum' => 8760,
        ],
        'GUILDS_WARS_WARS_UNILATERAL_DECLARATION_ENABLED' => [
            'game-guild-wars.unilateral_enabled', 'Unilateral war declaration', 'Allow a guild to declare a war without opponent acceptance when the engine supports war writes.',
            false, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Enabling this allows a qualifying guild to declare war without its opponent accepting.',
        ],
        'GUILDS_WARS_WARS_UNILATERAL_NOTICE_TIME' => [
            'game-guild-wars.unilateral_notice_minutes', 'Unilateral war notice', 'Delay before an approved unilateral declaration is due. 0 means no delay.',
            1440, 'type' => 'duration', 'unit' => 'm', 'minimum' => 0, 'maximum' => 525600,
            'dependsOn' => 'GUILDS_WARS_WARS_UNILATERAL_DECLARATION_ENABLED',
        ],
        'GUILDS_WARS_WARS_SURRENDER_WAITING_TIME' => [
            'game-guild-wars.surrender_after_days', 'Surrender waiting period', 'Time before a side may surrender in a newly declared war.',
            1, 'type' => 'duration', 'unit' => 'd', 'minimum' => 0, 'maximum' => 365,
        ],
        'GUILDS_WARS_WARS_SURRENDER_ALLOWED_SIDES' => [
            'game-guild-wars.surrender_sides', 'Sides that may surrender', 'Choose which side may surrender under the terms of new wars.',
            'both', 'type' => 'choice', 'choices' => ['both', 'aggressor', 'defender'],
        ],
    ]],
    ['Guilds & Wars', 'Synchronization', [
        'GUILDS_WARS_ADVANCED_GUILD_SYNC_ENABLED' => [
            'game-guilds.sync_enabled', 'Guild synchronization', 'Refresh the local snapshot of game guilds.',
            true, 'type' => 'boolean',
        ],
        'GUILDS_WARS_ADVANCED_GUILD_SYNC_SCHEDULE' => [
            'game-guilds.sync_schedule', 'Guild sync schedule', 'Five-part cron expression for refreshing guild data.',
            '*/5 * * * *', 'type' => 'cron',
            'dependsOn' => 'GUILDS_WARS_ADVANCED_GUILD_SYNC_ENABLED',
        ],
        'GUILDS_WARS_ADVANCED_GUILD_MAXIMUM_ROWS' => [
            'game-guilds.maximum_rows', 'Guild snapshot limit',
            'Maximum guild records permitted in a source snapshot.',
            100000, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
        ],
        'GUILDS_WARS_ADVANCED_WAR_SYNC_ENABLED' => [
            'game-guilds.wars_sync_enabled', 'War synchronization', 'Refresh the local snapshot of game guild wars.',
            true, 'type' => 'boolean',
        ],
        'GUILDS_WARS_ADVANCED_WAR_SYNC_SCHEDULE' => [
            'game-guilds.wars_sync_schedule', 'War sync schedule', 'Five-part cron expression for refreshing guild wars.',
            '*/5 * * * *', 'type' => 'cron', 'dependsOn' => 'GUILDS_WARS_ADVANCED_WAR_SYNC_ENABLED',
        ],
    ]],
    ['Houses', 'Catalog', [
        'HOUSES_CATALOG_PUBLIC_ENABLED' => [
            'game-houses.enabled', 'Public house catalog', 'Show the house catalog on the public portal.',
            true, 'type' => 'boolean',
        ],
        'HOUSES_CATALOG_PER_PAGE' => [
            'game-houses.per_page', 'Houses per page', 'Maximum houses displayed on one catalog page.',
            25, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'HOUSES_CATALOG_NATIVE_PRICE_PER_SQM' => [
            'game-houses.native_price_per_sqm', 'Displayed native price per sqm', 'Displays the native server price without changing TFS. Empty means unknown and -1 means disabled.',
            1000, 'type' => 'nullable_integer', 'minimum' => -1, 'maximum' => 2147483647,
        ],
    ]],
    ['Houses', 'Auctions and sales', [
        'HOUSES_AUCTIONS_SALES_PRIMARY_AUCTION_DURATION_TIME' => [
            'game-houses.auctions.duration_hours', 'Primary auction duration', 'Duration of a newly started primary house auction.',
            48, 'type' => 'duration', 'unit' => 'h', 'minimum' => 1, 'maximum' => 8760,
        ],
        'HOUSES_AUCTIONS_SALES_BIDDER_MIN_LEVEL' => [
            'game-houses.auctions.minimum_level', 'Minimum bidder level', 'Required character level for bidding in newly created auctions.',
            8, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
        ],
        'HOUSES_AUCTIONS_SALES_PRIMARY_BID_PREMIUM_REQUIRED' => [
            'game-houses.auctions.premium_required', 'Premium required for primary bidding', 'Require premium for newly created primary house auctions.',
            true, 'type' => 'boolean',
        ],
        'HOUSES_AUCTIONS_SALES_MIN_BID_INCREMENT' => [
            'game-houses.auctions.bid_increment', 'Minimum bid increment', 'Minimum gold increase between bids in new primary auctions.',
            1000, 'type' => 'integer', 'minimum' => 1, 'maximum' => 2147483647,
        ],
        'HOUSES_AUCTIONS_SALES_LATE_BID_EXTENSION_WINDOW_TIME' => [
            'game-houses.auctions.anti_sniping_seconds', 'Late-bid extension window', 'Late-bid extension window for new auctions. 0 disables it.',
            0, 'type' => 'duration', 'unit' => 's', 'minimum' => 0, 'maximum' => 86400,
        ],
        'HOUSES_AUCTIONS_SALES_LATE_BID_EXTENSION_CAP_TIME' => [
            'game-houses.auctions.maximum_extension_seconds', 'Total late-bid extension cap', 'Maximum combined extension for a newly created auction.',
            3600, 'type' => 'duration', 'unit' => 's', 'minimum' => 0, 'maximum' => 604800,
        ],
        'HOUSES_AUCTIONS_SALES_MAX_HOUSES_PER_CHARACTER' => [
            'game-houses.auctions.maximum_per_character', 'Houses per character', 'Maximum personal houses for one character under new terms.',
            1, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'HOUSES_AUCTIONS_SALES_MAX_HOUSES_PER_ACCOUNT' => [
            'game-houses.auctions.maximum_per_account', 'Houses per account', 'Maximum personal houses for one game account under new terms.',
            2, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'HOUSES_AUCTIONS_SALES_SHARE_GUILD_PERSONAL_LIMITS' => [
            'game-houses.auctions.guild_houses_shared_limit', 'Share guild and personal limits', 'Count guild houses within the personal house limit for new terms.',
            false, 'type' => 'boolean',
        ],
        'HOUSES_AUCTIONS_SALES_MAX_GUILD_HOUSES_PER_CHARACTER' => [
            'game-houses.auctions.maximum_guild_per_character', 'Guild houses per character', 'Separate guild-house limit per character when limits are independent.',
            1, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'HOUSES_AUCTIONS_SALES_MAX_GUILD_HOUSES_PER_ACCOUNT' => [
            'game-houses.auctions.maximum_guild_per_account', 'Guild houses per account', 'Separate guild-house limit per account when limits are independent.',
            1, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'HOUSES_AUCTIONS_SALES_LISTING_FEE_ENABLED' => [
            'game-houses.sales.listing_fee_enabled', 'Charge a house listing fee',
            'Charge the owner’s character bank when a new private house sale is published.',
            false, 'type' => 'boolean',
            'impact' => 'Enabling this setting deducts in-game gold from sellers of newly listed private houses.',
        ],
        'HOUSES_AUCTIONS_SALES_LISTING_FEE_MODE' => [
            'game-houses.sales.listing_fee_mode', 'House listing fee calculation',
            'Use a fixed gold amount per listing or multiply the rate by the house area in sqm.',
            'fixed', 'type' => 'choice', 'choices' => ['fixed', 'per_sqm'],
            'dependsOn' => 'HOUSES_AUCTIONS_SALES_LISTING_FEE_ENABLED',
            'impact' => 'Changes how much in-game gold future private house listings can cost.',
        ],
        'HOUSES_AUCTIONS_SALES_LISTING_FEE_GOLD' => [
            'game-houses.sales.listing_fee_gold', 'House listing fee in gold',
            'The total fee in Fixed mode or the price per sqm in Per sqm mode.',
            1000, 'type' => 'integer', 'minimum' => 1, 'maximum' => PHP_INT_MAX,
            'dependsOn' => 'HOUSES_AUCTIONS_SALES_LISTING_FEE_ENABLED',
            'impact' => 'Changes the gold charged when a player publishes a new private house listing.',
        ],
        'HOUSES_AUCTIONS_SALES_RESALE_DURATION_TIME' => [
            'game-houses.sales.duration_hours', 'Resale duration', 'Duration applied to newly published resale auctions.',
            24, 'type' => 'duration', 'unit' => 'h', 'minimum' => 1, 'maximum' => 8760,
        ],
        'HOUSES_ADVANCED_PERSONAL_SALES_PER_HOUR' => [
            'game-houses.sales.publications_per_hour', 'Personal sales per hour', 'Limit personal house-sale publications in one hour.',
            1, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'HOUSES_ADVANCED_GUILD_SALES_PER_HOUR' => [
            'game-houses.sales.guild_publications_per_hour', 'Guild sales per hour', 'Limit guild house-sale publications in one hour.',
            1, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'HOUSES_AUCTIONS_SALES_OUTBID_MAIL_ENABLED' => [
            'game-houses.outbid_mail_enabled', 'Email on higher bid', 'Notify a bidder by email after the game confirms a higher bid.',
            true, 'type' => 'boolean',
        ],
        'HOUSES_AUCTIONS_SALES_GUILD_SALE_APPROVAL_MAIL_ENABLED' => [
            'game-houses.sales.guild_approval_mail_enabled', 'Email guild sale reviewers', 'Notify eligible administrators when a guild sale is submitted for approval.',
            true, 'type' => 'boolean',
        ],
        'HOUSES_AUCTIONS_SALES_VISIBLE_ACCOUNT_BID_ROWS' => [
            'game-houses.account_bids_visible_rows', 'Visible account bid rows', 'Number of bid entries visible before the account list scrolls.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 20,
        ],
    ]],
    ['Houses', 'Rent', [
        'HOUSES_RENT_ENABLED' => [
            'game-houses.rent.enabled', 'LAAC rent collection', 'Enable rent collection when write mode and the engine rent integration are ready.',
            false, 'type' => 'boolean', 'confirm' => true,
            'requires' => ['HOUSES_CATALOG_MODE' => 'read_write'], 'requirementsWhen' => true,
            'impact' => 'Enabling rent collection can charge owners in game and trigger loss of ownership for unpaid '
                .'rent.',
        ],
        'HOUSES_RENT_BILLING_INTERVAL_TIME' => [
            'game-houses.rent.interval', 'Billing interval', 'Time between new rent bills, such as 30d.',
            '30d', 'type' => 'rent_duration',
        ],
        'HOUSES_RENT_RETRY_INTERVAL_TIME' => [
            'game-houses.rent.retry', 'Rent retry interval', 'Time between collection attempts for a new bill, such as 1d.',
            '1d', 'type' => 'rent_duration',
        ],
        'HOUSES_RENT_GRACE_PERIOD_TIME' => [
            'game-houses.rent.grace', 'Rent grace period', 'Time allowed for a new overdue rent bill, such as 7d.',
            '7d', 'type' => 'rent_duration',
            'impact' => 'A shorter grace period can make a house eligible for loss of ownership sooner after unpaid '
                .'rent.',
        ],
        'HOUSES_RENT_MAX_COLLECTION_ATTEMPTS' => [
            'game-houses.rent.maximum_attempts', 'Rent collection attempts', 'Maximum collection attempts allowed on a new bill.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'HOUSES_RENT_MAX_GAME_WARNINGS' => [
            'game-houses.rent.maximum_warnings', 'In-game rent warnings', 'Maximum regular warnings on a new bill. 0 disables in-game warnings.',
            3, 'type' => 'integer', 'minimum' => 0, 'maximum' => 100,
        ],
        'HOUSES_RENT_NOTICE_MAIL_ENABLED' => [
            'game-houses.rent.mail_enabled', 'Rent notices by email', 'Send supported rent and premium notices by email.',
            true, 'type' => 'boolean',
        ],
        'HOUSES_RENT_OWNERSHIP_PREMIUM_REQUIRED' => [
            'game-houses.rent.premium_required', 'Premium required for ownership', 'Require an active premium subscription for house ownership subject to the grace period.',
            false, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Requiring premium can make existing owners lose their house after the premium grace period.',
        ],
        'HOUSES_RENT_PREMIUM_GRACE_PERIOD_TIME' => [
            'game-houses.rent.premium_grace', 'Premium ownership grace', 'Grace time after losing premium ownership eligibility, such as 7d.',
            '7d', 'type' => 'rent_duration',
            'impact' => 'A shorter premium grace period can accelerate house removal after premium expires.',
        ],
        'HOUSES_RENT_PREMIUM_REMINDER_INTERVAL_TIME' => [
            'game-houses.rent.premium_reminder_interval', 'Premium reminder interval', 'Time between premium ownership reminders during grace, such as 1d.',
            '1d', 'type' => 'rent_duration',
        ],
        'HOUSES_RENT_PERMANENT_BAN_GRACE_PERIOD_TIME' => [
            'game-houses.rent.ban_grace', 'Permanent ban grace period', 'Waiting time applied to a new ownership review after a permanent ban, such as 30d.',
            '30d', 'type' => 'rent_duration',
            'impact' => 'A shorter grace period can accelerate the loss of a house owned by a permanently banned '
                .'player.',
        ],
    ]],
    ['Houses', 'Synchronization', [
        'HOUSES_ADVANCED_HOUSE_SYNC_ENABLED' => [
            'game-houses.sync_enabled', 'House synchronization', 'Refresh the house catalog snapshot from the game server.',
            true, 'type' => 'boolean',
        ],
        'HOUSES_ADVANCED_HOUSE_SYNC_SCHEDULE' => [
            'game-houses.sync_schedule', 'House sync schedule', 'Five-part cron expression for refreshing house snapshots.',
            '*/5 * * * *', 'type' => 'cron', 'dependsOn' => 'HOUSES_ADVANCED_HOUSE_SYNC_ENABLED',
        ],
        'HOUSES_ADVANCED_HOUSE_SNAPSHOT_MAX_AGE_TIME' => [
            'game-houses.stale_after_seconds', 'House freshness period', 'Age at which a house snapshot is no longer considered fresh.',
            900, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
        ],
        'HOUSES_ADVANCED_MAXIMUM_ROWS' => [
            'game-houses.maximum_rows', 'House snapshot limit',
            'Maximum houses accepted in a complete source snapshot.',
            10000,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 100000,
            'dependsOn' => 'HOUSES_ADVANCED_HOUSE_SYNC_ENABLED',
        ],
    ]],
];
