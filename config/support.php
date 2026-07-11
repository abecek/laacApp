<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Public Support Tickets
    |--------------------------------------------------------------------------
    |
    | Ticket creation is protected by backend rate limiting and later may be
    | guarded by a real CAPTCHA provider. Guest ticketing stays available, but
    | attachments are restricted to authenticated public users only.
    |
    */

    'tickets' => [
        'enabled' => env('SUPPORT_TICKETS_ENABLED', true),
        'rate_limit_max_attempts' => env('SUPPORT_TICKET_RATE_LIMIT_MAX_ATTEMPTS', 1),
        'rate_limit_decay_seconds' => env('SUPPORT_TICKET_RATE_LIMIT_DECAY_SECONDS', 900),
    ],

    'attachments' => [
        'enabled' => env('SUPPORT_TICKET_ATTACHMENTS_ENABLED', true),
        'disk' => env('SUPPORT_TICKET_ATTACHMENT_DISK', 'local'),
        'directory' => env('SUPPORT_TICKET_ATTACHMENT_DIRECTORY', 'support/attachments'),
        'max_files' => env('SUPPORT_TICKET_ATTACHMENT_MAX_FILES', 3),
        'max_file_size_kb' => env('SUPPORT_TICKET_ATTACHMENT_MAX_FILE_SIZE_KB', 4096),
    ],

    'captcha' => [
        'enabled' => env('SUPPORT_TICKET_CAPTCHA_ENABLED', false),
    ],

    'public_thread' => [
        'show_admin_nickname' => env('SUPPORT_TICKET_PUBLIC_THREAD_SHOW_ADMIN_NICKNAME', true),
        'max_consecutive_public_replies' => env('SUPPORT_TICKET_PUBLIC_THREAD_MAX_CONSECUTIVE_PUBLIC_REPLIES', 3),
        'guest_access_token_ttl_minutes' => env('SUPPORT_TICKET_GUEST_THREAD_TOKEN_TTL_MINUTES', 4320),
        'public_message_edit_window_seconds' => env('SUPPORT_TICKET_PUBLIC_MESSAGE_EDIT_WINDOW_SECONDS', 0),
        'admin_message_edit_window_seconds' => env('SUPPORT_TICKET_ADMIN_MESSAGE_EDIT_WINDOW_SECONDS', 0),
    ],
];
