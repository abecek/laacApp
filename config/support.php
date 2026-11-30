<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;
use App\Application\Settings\SizeEnvironment;

return [
    /*
    |--------------------------------------------------------------------------
    | Public Support Tickets
    |--------------------------------------------------------------------------
    |
    | Ticket creation is protected by backend rate limiting and the shared
    | human-challenge provider. Guest ticketing stays available, but attachments
    | are restricted to authenticated public users only.
    |
    */

    'tickets' => [
        'enabled' => env('SUPPORT_TICKETS_PUBLIC_ENABLED', true),
        'rate_limit_max_attempts' => env('SUPPORT_ADVANCED_TICKET_REQUESTS_PER_WINDOW', 1),
        'rate_limit_decay_seconds' => DurationEnvironment::read('SUPPORT_ADVANCED_TICKET_RATE_LIMIT_WINDOW_TIME', 900),
    ],

    'attachments' => [
        'enabled' => env('SUPPORT_ATTACHMENTS_ENABLED', true),
        'disk' => env('SUPPORT_TICKET_ATTACHMENT_DISK', 'local'),
        'directory' => env('SUPPORT_TICKET_ATTACHMENT_DIRECTORY', 'support/attachments'),
        'max_files' => env('SUPPORT_ATTACHMENTS_MAX_FILES', 3),
        'max_file_bytes' => SizeEnvironment::read('SUPPORT_ATTACHMENTS_MAX_FILE_SIZE'),
        'preview_max_file_bytes' => SizeEnvironment::read('SUPPORT_ATTACHMENTS_PREVIEW_MAX_SIZE'),
        'retention' => [
            'enabled' => env('SUPPORT_ADVANCED_ATTACHMENT_RETENTION_ENABLED', false),
            'schedule' => env('SUPPORT_ADVANCED_ATTACHMENT_RETENTION_SCHEDULE', '5 * * * *'),
            'after_seconds' => DurationEnvironment::read('SUPPORT_ADVANCED_ATTACHMENT_RETENTION_TIME', 2_592_000),
            'mode' => env('SUPPORT_ADVANCED_ATTACHMENT_RETENTION_MODE', 'delete'),
            'batch_size' => env('SUPPORT_ADVANCED_ATTACHMENT_RETENTION_BATCH_SIZE', 100),
            'archive_directory' => env(
                'SUPPORT_TICKET_ATTACHMENT_RETENTION_ARCHIVE_DIRECTORY',
                'support/attachments-archive',
            ),
        ],
    ],

    'public_thread' => [
        'show_admin_nickname' => env('SUPPORT_TICKETS_SHOW_ADMIN_NICKNAME', true),
        'max_consecutive_public_replies' => env('SUPPORT_TICKETS_MAX_CONSECUTIVE_PUBLIC_REPLIES', 3),
        'guest_access_token_ttl_minutes' => DurationEnvironment::read('SUPPORT_TICKETS_GUEST_LINK_TTL_TIME', 4320),
        'public_message_edit_window_seconds' => DurationEnvironment::read('SUPPORT_TICKETS_PLAYER_EDIT_WINDOW_TIME', 0),
        'admin_message_edit_window_seconds' => DurationEnvironment::read('SUPPORT_TICKETS_ADMIN_EDIT_WINDOW_TIME', 0),
    ],

    'operations' => [
        'auto_close_resolved' => [
            'enabled' => env('SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_ENABLED', false),
            'schedule' => env('SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_SCHEDULE', '*/15 * * * *'),
            'after_seconds' => DurationEnvironment::read('SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_GRACE_TIME', 86_400),
            'batch_size' => env('SUPPORT_ADVANCED_AUTO_CLOSE_RESOLVED_BATCH_SIZE', 100),
        ],
    ],
];
