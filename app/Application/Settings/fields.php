<?php

declare(strict_types=1);

return [
    ['Portal & Content', 'Appearance', [
        'PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME' => [
            'themes.public.active', 'Public theme', 'Select the installed theme used by the public portal.',
            'main', 'type' => 'theme',
        ],
        'PORTAL_CONTENT_APPEARANCE_THEME_PREVIEW_URLS_ENABLED' => [
            'themes.public.preview_enabled', 'Theme preview URLs',
            'Allow visitors to open a theme by adding its name to a public page URL. The public theme still applies to links without a theme prefix.',
            false, 'type' => 'boolean',
        ],
        'PORTAL_CONTENT_APPEARANCE_HEADER_TITLE' => [
            'themes.public.header_title', 'Header title',
            'Set the public header title. Leave it blank to use VITE_APP_NAME or APP_NAME.',
            null,
        ],
        'PORTAL_CONTENT_APPEARANCE_SHOW_HEADER_TITLE' => [
            'themes.public.show_header_title', 'Show header title',
            'Show the portal name in the header.',
            true, 'type' => 'boolean',
        ],
        'PORTAL_CONTENT_APPEARANCE_SHOW_FOOTER_VERSION' => [
            'themes.public.show_footer_version', 'Show version in public footer',
            'Display the installed LAAC version in the footer of every public theme.',
            true, 'type' => 'boolean',
        ],
        'PORTAL_CONTENT_APPEARANCE_MAIN_LOGO' => [
            'themes.public.banner', 'Header banner',
            'Choose a wide image for all public themes. Clear the selection to use each theme’s default banner.',
            null, 'type' => 'media_asset', 'permission' => 'content.media.view',
        ],
        'PORTAL_CONTENT_APPEARANCE_PAGE_BACKGROUND' => [
            'themes.public.page_background', 'Page background',
            'Choose a background image for all public themes. Clear the selection to use each theme’s default background.',
            null, 'type' => 'media_asset', 'permission' => 'content.media.view',
        ],
    ]],
    ['Portal & Content', 'Homepage and lists', [
        'PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_COUNT' => [
            'content.public.homepage_news_limit', 'Homepage news count', 'Number of recent news items displayed on the homepage.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 25,
        ],
        'PORTAL_CONTENT_HOMEPAGE_LISTS_FEATURED_PREVIEW_BLOCKS' => [
            'content.public.homepage_featured_preview_blocks', 'Featured preview blocks', 'Number of complete content blocks visible before expanding the featured news item.',
            5, 'type' => 'integer', 'minimum' => 1, 'maximum' => 10,
        ],
        'PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_PER_PAGE' => [
            'content.public.news_per_page', 'News per page', 'Number of entries on each page of the public news archive.',
            10, 'type' => 'integer', 'minimum' => 1, 'maximum' => 25,
        ],
        'PORTAL_CONTENT_HOMEPAGE_LISTS_CHANGELOG_ENABLED' => [
            'content.public.changelog_enabled', 'Public Changelog',
            'Show the Changelog archive and published entries on the public portal.',
            true, 'type' => 'boolean',
        ],
        'PORTAL_CONTENT_HOMEPAGE_LISTS_CHANGELOG_PER_PAGE' => [
            'content.public.changelog_per_page', 'Changelog entries per page', 'Number of entries on each public changelog page.',
            10, 'type' => 'integer', 'minimum' => 1, 'maximum' => 25,
            'dependsOn' => 'PORTAL_CONTENT_HOMEPAGE_LISTS_CHANGELOG_ENABLED',
        ],
    ]],
    ['Portal & Content', 'Publishing and SEO', [
        'PORTAL_CONTENT_PUBLISHING_SEO_SCHEDULED_PUBLICATION_ENABLED' => [
            'content.publication.enabled', 'Scheduled publication', 'Run the job that publishes due CMS entries.',
            true, 'type' => 'boolean',
        ],
        'PORTAL_CONTENT_ADVANCED_PUBLICATION_SCHEDULE' => [
            'content.publication.schedule', 'Publication schedule', 'Five-part cron expression for publishing due entries.',
            '*/10 * * * *', 'type' => 'cron',
            'dependsOn' => 'PORTAL_CONTENT_PUBLISHING_SEO_SCHEDULED_PUBLICATION_ENABLED',
        ],
        'PORTAL_CONTENT_ADVANCED_PUBLICATION_BATCH_SIZE' => [
            'content.publication.batch_size', 'Scheduled publication batch size',
            'Maximum due content entries published per run.',
            100,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
            'dependsOn' => 'PORTAL_CONTENT_PUBLISHING_SEO_SCHEDULED_PUBLICATION_ENABLED',
        ],
        'PORTAL_CONTENT_PUBLISHING_SEO_SITEMAP_ENABLED' => [
            'content.sitemap.enabled', 'Public sitemap', 'Generate and advertise the public sitemap.',
            true, 'type' => 'boolean',
        ],
        'PORTAL_CONTENT_ADVANCED_SITEMAP_SCHEDULE' => [
            'content.sitemap.schedule', 'Sitemap schedule', 'Five-part cron expression for rebuilding the public sitemap.',
            '0 2 * * *', 'type' => 'cron',
            'dependsOn' => 'PORTAL_CONTENT_PUBLISHING_SEO_SITEMAP_ENABLED',
        ],
    ]],
    ['Media, Gallery & Downloads', 'Media library', [
        'MEDIA_GALLERY_DOWNLOADS_MEDIA_LIBRARY_ENABLED' => [
            'content.media.enabled', 'Media library', 'Allow administrators to use the CMS media library.',
            true, 'type' => 'boolean',
        ],
        'MEDIA_GALLERY_DOWNLOADS_MEDIA_LIBRARY_MAX_IMAGE_SIZE' => [
            'content.media.max_file_bytes', 'Image size limit', 'Maximum size of a new editorial image upload.',
            5_242_880, 'type' => 'size', 'minimum' => 1_024, 'maximum' => 10_485_760,
        ],
        'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_IMAGE_WIDTH_PX' => [
            'content.media.max_width', 'Maximum image width (px)', 'Reject new editorial uploads wider than this pixel limit.',
            12000, 'type' => 'integer', 'minimum' => 1, 'maximum' => 12000,
        ],
        'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_IMAGE_HEIGHT_PX' => [
            'content.media.max_height', 'Maximum image height (px)', 'Reject new editorial uploads taller than this pixel limit.',
            12000, 'type' => 'integer', 'minimum' => 1, 'maximum' => 12000,
        ],
        'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_IMAGE_PIXELS' => [
            'content.media.max_pixels', 'Maximum total image pixels', 'Reject new editorial uploads above this total pixel count.',
            40000000, 'type' => 'integer', 'minimum' => 1, 'maximum' => 40000000,
        ],
        'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_THUMBNAIL_EDGE_PX' => [
            'content.media.thumbnail_max_size', 'Thumbnail longest edge (px)', 'Maximum edge length for newly generated editorial thumbnails.',
            480, 'type' => 'integer', 'minimum' => 1, 'maximum' => 2048,
        ],
    ]],
    ['Media, Gallery & Downloads', 'Media cleanup', [
        'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_ENABLED' => [
            'content.media.orphan_cleanup.enabled', 'Purge deleted media', 'Enable permanent cleanup of eligible deleted, unused files.',
            false, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Enabling cleanup permanently removes eligible media files that are no longer referenced.',
        ],
        'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_SCHEDULE' => [
            'content.media.orphan_cleanup.schedule', 'Media cleanup schedule', 'Five-part cron expression for the unused media cleanup job.',
            '30 3 * * *', 'type' => 'cron',
            'dependsOn' => 'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_ENABLED',
        ],
        'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_GRACE_TIME' => [
            'content.media.orphan_cleanup.grace_seconds', 'Media cleanup grace period', 'Minimum time a deleted file must remain eligible before cleanup. Shortening it can affect files already deleted.',
            86400, 'type' => 'duration', 'unit' => 's', 'minimum' => 0, 'maximum' => 315360000,
            'dependsOn' => 'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_ENABLED', 'confirm' => true,
            'impact' => 'A shorter grace period can make already deleted media eligible for permanent removal sooner.',
        ],
        'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_BATCH_SIZE' => [
            'content.media.orphan_cleanup.batch_size', 'Media cleanup batch size',
            'Maximum orphaned media objects cleaned up per run.',
            100,
            'type' => 'integer', 'minimum' => 1, 'maximum' => 1000,
            'dependsOn' => 'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_ENABLED',
        ],
    ]],
    ['Media, Gallery & Downloads', 'Public gallery', [
        'MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_ENABLED' => [
            'gallery.enabled', 'Public gallery', 'Expose the public gallery, published albums, and their image routes.',
            false, 'type' => 'boolean',
        ],
        'MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_ENABLED' => [
            'gallery.sidebar_enabled', 'Gallery panel', 'Show a preview of a published gallery album on public pages.',
            true, 'type' => 'boolean', 'dependsOn' => 'MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_ENABLED',
        ],
        'MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_AUTOPLAY_TIME' => [
            'gallery.sidebar_autoplay_seconds', 'Photo rotation interval', 'Time between automatic photo changes in the gallery panel. 0 disables autoplay.',
            7, 'type' => 'duration', 'unit' => 's', 'minimum' => 0, 'maximum' => 2147483,
            'dependsOn' => 'MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_ENABLED',
        ],
    ]],
    ['Media, Gallery & Downloads', 'Downloads', [
        'MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_MAX_PACKAGE_SIZE' => [
            'downloads.max_file_bytes', 'Maximum package size', 'Maximum size of a single versioned release package.',
            536_870_912, 'type' => 'size',
        ],
        'MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_KEEP_OLDER_RELEASES' => [
            'downloads.keep_older_releases', 'Keep older releases available', 'Allow versioned access to older published downloads alongside the latest and explicitly retained releases.',
            true, 'type' => 'boolean',
        ],
        'MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_API_TOKEN_REQUIRED' => [
            'downloads.api_auth', 'Require launcher API tokens', 'Require a resource-scoped Bearer token for the public Downloads JSON API.',
            false, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Enabling this requires a valid token for every launcher API request. Disabling it makes '
                .'published release metadata public.',
        ],
    ]],
    ['Support', 'Tickets', [
        'SUPPORT_TICKETS_PUBLIC_ENABLED' => [
            'support.tickets.enabled', 'Public support tickets', 'Allow players and guests to open support tickets.',
            true, 'type' => 'boolean',
        ],
        'SUPPORT_ADVANCED_TICKET_REQUESTS_PER_WINDOW' => [
            'support.tickets.rate_limit_max_attempts', 'Ticket requests per window', 'Maximum requests allowed during the support submission rate-limit window.',
            1, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'SUPPORT_ADVANCED_TICKET_RATE_LIMIT_WINDOW_TIME' => [
            'support.tickets.rate_limit_decay_seconds', 'Ticket rate-limit window', 'Time before the support submission quota is replenished.',
            900, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 86400,
        ],
        'SUPPORT_TICKETS_SHOW_ADMIN_NICKNAME' => [
            'support.public_thread.show_admin_nickname', 'Show admin nickname', 'Display the replying administrator’s nickname to the requester.',
            true, 'type' => 'boolean',
        ],
        'SUPPORT_TICKETS_MAX_CONSECUTIVE_PUBLIC_REPLIES' => [
            'support.public_thread.max_consecutive_public_replies', 'Consecutive replies', 'Maximum consecutive public responses allowed before support replies.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 100,
        ],
        'SUPPORT_TICKETS_GUEST_LINK_TTL_TIME' => [
            'support.public_thread.guest_access_token_ttl_minutes', 'Guest link validity', 'Lifetime of new guest support access links.',
            4320, 'type' => 'duration', 'unit' => 'm', 'minimum' => 1, 'maximum' => 525600,
            'impact' => 'Anyone with a valid guest link can access that ticket until the link expires.',
        ],
        'SUPPORT_TICKETS_PLAYER_EDIT_WINDOW_TIME' => [
            'support.public_thread.public_message_edit_window_seconds', 'Player edit window', 'Time allowed to edit a new public reply. 0 disables editing.',
            180, 'type' => 'duration', 'unit' => 's', 'minimum' => 0, 'maximum' => 86400,
        ],
        'SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME' => [
            'support.public_thread.admin_message_edit_window_seconds', 'Admin edit window', 'Time allowed to edit a new administrator reply. 0 disables editing.',
            300, 'type' => 'duration', 'unit' => 's', 'minimum' => 0, 'maximum' => 86400,
        ],
    ]],
    ['Support', 'Attachments', [
        'SUPPORT_ATTACHMENTS_ENABLED' => [
            'support.attachments.enabled', 'Attachments', 'Allow signed-in players to attach images to tickets.',
            true, 'type' => 'boolean', 'dependsOn' => 'SUPPORT_TICKETS_PUBLIC_ENABLED',
        ],
        'SUPPORT_ATTACHMENTS_MAX_FILES' => [
            'support.attachments.max_files', 'Maximum attachment count', 'Maximum files attached to a single message.',
            3, 'type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'dependsOn' => 'SUPPORT_ATTACHMENTS_ENABLED',
        ],
        'SUPPORT_ATTACHMENTS_MAX_FILE_SIZE' => [
            'support.attachments.max_file_bytes', 'Attachment size limit',
            'Maximum size of a newly uploaded ticket attachment.',
            4_194_304, 'type' => 'size', 'minimum' => 131_072, 'maximum' => 20_971_520,
            'dependsOn' => 'SUPPORT_ATTACHMENTS_ENABLED',
        ],
        'SUPPORT_ATTACHMENTS_PREVIEW_MAX_SIZE' => [
            'support.attachments.preview_max_file_bytes', 'Preview size limit',
            'Largest attachment that the portal can preview inline.',
            4_194_304, 'type' => 'size', 'minimum' => 131_072, 'maximum' => 20_971_520,
            'dependsOn' => 'SUPPORT_ATTACHMENTS_ENABLED',
        ],
    ]],
    ['Support', 'Attachment retention', [
        'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_ENABLED' => [
            'support.attachments.retention.enabled', 'Attachment retention', 'Apply automated archive or delete rules to eligible attachments.',
            true, 'type' => 'boolean', 'confirm' => true,
            'impact' => 'Enabling retention lets the scheduled job archive or permanently delete existing '
                .'eligible ticket attachments.',
        ],
        'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_SCHEDULE' => [
            'support.attachments.retention.schedule', 'Retention schedule', 'Five-part cron expression for processing attachment retention.',
            '5 * * * *', 'type' => 'cron',
            'dependsOn' => 'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_ENABLED',
        ],
        'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_TIME' => [
            'support.attachments.retention.after_seconds', 'Attachment retention period', 'Age at which a closed-ticket attachment is eligible. Shortening it can affect existing files.',
            2592000, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 315360000,
            'dependsOn' => 'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_ENABLED', 'confirm' => true,
            'impact' => 'Shortening the period can make existing attachments eligible for archival or permanent '
                .'deletion sooner.',
        ],
        'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_MODE' => [
            'support.attachments.retention.mode', 'Retention action', 'Choose whether eligible files are archived or permanently deleted.',
            'delete', 'type' => 'choice', 'choices' => ['archive', 'delete'],
            'dependsOn' => 'SUPPORT_ADVANCED_ATTACHMENT_RETENTION_ENABLED', 'confirm' => true,
            'impact' => 'Delete mode permanently removes eligible ticket attachments instead of keeping an archive.',
        ],
    ]],
    ['Support', 'Automation', [
        'SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_ENABLED' => [
            'support.operations.auto_close_resolved.enabled', 'Close resolved tickets automatically', 'Close tickets that remain resolved for the configured time.',
            true, 'type' => 'boolean',
        ],
        'SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_SCHEDULE' => [
            'support.operations.auto_close_resolved.schedule', 'Automatic closing schedule', 'Five-part cron expression for closing resolved tickets.',
            '*/15 * * * *', 'type' => 'cron',
            'dependsOn' => 'SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_ENABLED',
        ],
        'SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_GRACE_TIME' => [
            'support.operations.auto_close_resolved.after_seconds', 'Resolved ticket grace period', 'Time a ticket must remain resolved before automatic closure.',
            259200, 'type' => 'duration', 'unit' => 's', 'minimum' => 1, 'maximum' => 315360000,
            'dependsOn' => 'SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_ENABLED',
        ],
    ]],
    ['Integrations', 'Email delivery', [
        'INTEGRATIONS_EMAIL_DELIVERY_TRANSPORT' => [
            'mail.default', 'Outgoing mail transport', 'Select SMTP, log-only mail, or another installed Laravel mail transport.',
            'log', 'type' => 'choice', 'choices' => ['smtp', 'log', 'array', 'sendmail', 'failover', 'ses', 'postmark', 'resend', 'roundrobin'], 'confirm' => true,
            'impact' => 'Mail delivery affects email verification, password resets and account recovery.',
        ],
        'INTEGRATIONS_EMAIL_DELIVERY_FROM_ADDRESS' => [
            'mail.from.address', 'Sender address', 'Default From email address used for outbound LAAC mail.',
            'hello@example.com', 'type' => 'email',
            'impact' => 'An unapproved sender address can cause mail providers to reject verification and '
                .'recovery messages.',
        ],
        'INTEGRATIONS_EMAIL_DELIVERY_FROM_NAME' => [
            'mail.from.name', 'Sender name', 'Default From display name used for outbound LAAC mail.',
            'LAAC Account Maker',
        ],
    ], [
        'requiresSecrets' => true,
    ]],
    ['Integrations', 'SMTP', [
        'INTEGRATIONS_SMTP_SCHEME' => [
            'mail.mailers.smtp.scheme', 'SMTP scheme', 'Select SMTP with negotiated TLS or implicit TLS over SMTPS.',
            null, 'type' => 'choice', 'choices' => ['smtp', 'smtps'],
            'impact' => 'The connection scheme controls how LAAC connects to the mail server and can prevent '
                .'mail delivery.',
        ],
        'INTEGRATIONS_SMTP_HOST' => [
            'mail.mailers.smtp.host', 'SMTP host', 'Hostname of the trusted mail server used for outgoing messages.',
            '127.0.0.1', 'type' => 'host', 'confirm' => true,
            'impact' => 'Use a trusted SMTP host because it receives mail content such as account recovery links.',
        ],
        'INTEGRATIONS_SMTP_PORT' => [
            'mail.mailers.smtp.port', 'SMTP port', 'TCP port of the SMTP service.',
            2525, 'type' => 'integer', 'minimum' => 1, 'maximum' => 65535, 'confirm' => true,
            'impact' => 'A port mismatch can stop mail delivery, including account verification and recovery.',
        ],
        'INTEGRATIONS_SMTP_USERNAME' => [
            'mail.mailers.smtp.username', 'SMTP username', 'Username used to authenticate to the SMTP server. Enter a new value to replace it.',
            null, 'type' => 'secret',
            'impact' => 'An incorrect SMTP username can stop delivery of account verification and recovery emails.',
        ],
        'INTEGRATIONS_SMTP_PASSWORD' => [
            'mail.mailers.smtp.password', 'SMTP password', 'Password used to authenticate to the SMTP server. Enter a new value to replace it.',
            null, 'type' => 'secret',
            'impact' => 'Invalid SMTP credentials can stop delivery of account verification and recovery emails.',
        ],
    ], [
        'requiresSecrets' => true,
    ]],
    ['Integrations', 'Turnstile', [
        'INTEGRATIONS_TURNSTILE_PROVIDER' => [
            'human-challenge.provider', 'Human verification provider', 'Choose whether to protect selected forms with Cloudflare Turnstile.',
            'disabled', 'type' => 'choice', 'choices' => ['disabled', 'turnstile'], 'confirm' => true,
            'impact' => 'Changing the verification provider affects every protected form, including admin login.',
        ],
        'INTEGRATIONS_TURNSTILE_PROTECTED_FORMS' => [
            'human-challenge.protected_purposes', 'Protected forms', 'Choose forms that require proof of human interaction.',
            ['admin-login', 'login', 'registration', 'password-reset-request', 'email-verification-resend', 'email-change-request', 'recovery-key-email-change', 'two-factor-recovery', 'support-ticket-create-guest', 'support-ticket-reply-guest'], 'type' => 'list', 'choices' => ['admin-login', 'login', 'registration', 'password-reset-request', 'email-verification-resend', 'email-change-request', 'recovery-key-email-change', 'two-factor-recovery', 'support-ticket-create-guest', 'support-ticket-reply-guest'], 'confirm' => true,
            'impact' => 'Changing this list can remove bot protection or require verification on a sign-in form.',
        ],
        'INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES' => [
            'human-challenge.turnstile.allowed_hostnames', 'Allowed hostnames', 'Accept Turnstile results only for the selected hostnames. Enter hostnames without schemes or paths.',
            ['laac.test'], 'type' => 'hosts', 'confirm' => true,
            'impact' => 'A hostname mismatch can reject valid submissions on protected forms, including admin login.',
        ],
        'INTEGRATIONS_TURNSTILE_SITE_KEY' => [
            'human-challenge.turnstile.site_key', 'Site key', 'Public key used by the Turnstile widget in browsers.',
            '', 'type' => 'text', 'confirm' => true,
            'impact' => 'A mismatched site key can prevent visitors from completing verification on protected forms.',
        ],
        'INTEGRATIONS_TURNSTILE_SECRET_KEY' => [
            'human-challenge.turnstile.secret_key', 'Secret key', 'Private key used to verify Turnstile submissions on the server.',
            '', 'type' => 'secret',
            'impact' => 'An invalid secret rejects verification on protected forms, including admin login when '
                .'it is protected.',
        ],
    ], [
        'requiresSecrets' => true,
    ]],
];
