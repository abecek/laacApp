<?php

declare(strict_types=1);

return [
    'public' => [
        'active' => env('PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME', 'main'),
        'fallback' => 'main',
        'preview_enabled' => env('PORTAL_CONTENT_APPEARANCE_THEME_PREVIEW_URLS_ENABLED', false),
        'brand_name' => env('VITE_APP_NAME'),
        'header_title' => env('PORTAL_CONTENT_APPEARANCE_HEADER_TITLE'),
        'show_header_title' => env('PORTAL_CONTENT_APPEARANCE_SHOW_HEADER_TITLE', true),
        'show_footer_version' => env('PORTAL_CONTENT_APPEARANCE_SHOW_FOOTER_VERSION', true),
        'banner' => env('PORTAL_CONTENT_APPEARANCE_MAIN_LOGO'),
        'page_background' => env('PORTAL_CONTENT_APPEARANCE_PAGE_BACKGROUND'),
    ],
];
