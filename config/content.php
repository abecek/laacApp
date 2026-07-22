<?php

declare(strict_types=1);

return [
    'public' => [
        'homepage_news_limit' => env('CONTENT_HOMEPAGE_NEWS_LIMIT', 5),
        'homepage_featured_preview_blocks' => env('CONTENT_HOMEPAGE_FEATURED_PREVIEW_BLOCKS', 3),
        'news_per_page' => env('CONTENT_NEWS_PER_PAGE', 10),
        'changelog_per_page' => env('CONTENT_CHANGELOG_PER_PAGE', 10),
    ],

    'publication' => [
        'enabled' => env('CONTENT_PUBLISH_DUE_ENABLED', true),
        'schedule' => env('CONTENT_PUBLISH_DUE_SCHEDULE', '*/10 * * * *'),
        'batch_size' => env('CONTENT_PUBLISH_DUE_BATCH_SIZE', 100),
    ],

    'sitemap' => [
        'enabled' => env('CONTENT_SITEMAP_ENABLED', true),
        'schedule' => env('CONTENT_SITEMAP_SCHEDULE', '0 2 * * *'),
        // Internal path override exists for automated tests; deployments publish the fixed public URL.
        'output_path' => public_path('sitemap.xml'),
    ],

    'media' => [
        'enabled' => env('CONTENT_MEDIA_ENABLED', true),
        'disk' => env('CONTENT_MEDIA_DISK', 'public'),
        'directory' => env('CONTENT_MEDIA_DIRECTORY', 'content/media'),
        'accepted_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
        'max_file_size_kb' => env('CONTENT_MEDIA_MAX_FILE_SIZE_KB', 5120),
        'max_width' => env('CONTENT_MEDIA_MAX_WIDTH', 12000),
        'max_height' => env('CONTENT_MEDIA_MAX_HEIGHT', 12000),
        'max_pixels' => env('CONTENT_MEDIA_MAX_PIXELS', 40000000),
        'thumbnail_max_size' => env('CONTENT_MEDIA_THUMBNAIL_MAX_SIZE', 480),
        'orphan_cleanup' => [
            'enabled' => env('CONTENT_MEDIA_ORPHAN_CLEANUP_ENABLED', false),
            'schedule' => env('CONTENT_MEDIA_ORPHAN_CLEANUP_SCHEDULE', '30 3 * * *'),
            'grace_seconds' => env('CONTENT_MEDIA_ORPHAN_GRACE_SECONDS', 86400),
            'batch_size' => env('CONTENT_MEDIA_ORPHAN_CLEANUP_BATCH_SIZE', 100),
        ],
    ],
];
