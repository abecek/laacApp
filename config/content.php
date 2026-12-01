<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;
use App\Application\Settings\SizeEnvironment;

return [
    'public' => [
        'homepage_news_limit' => env('PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_COUNT', 5),
        'homepage_featured_preview_blocks' => env('PORTAL_CONTENT_HOMEPAGE_LISTS_FEATURED_PREVIEW_BLOCKS', 3),
        'news_per_page' => env('PORTAL_CONTENT_HOMEPAGE_LISTS_NEWS_PER_PAGE', 10),
        'changelog_enabled' => env('PORTAL_CONTENT_HOMEPAGE_LISTS_CHANGELOG_ENABLED', true),
        'changelog_per_page' => env('PORTAL_CONTENT_HOMEPAGE_LISTS_CHANGELOG_PER_PAGE', 10),
    ],

    'publication' => [
        'enabled' => env('PORTAL_CONTENT_PUBLISHING_SEO_SCHEDULED_PUBLICATION_ENABLED', true),
        'schedule' => env('PORTAL_CONTENT_ADVANCED_PUBLICATION_SCHEDULE', '*/10 * * * *'),
        'batch_size' => env('PORTAL_CONTENT_ADVANCED_PUBLICATION_BATCH_SIZE', 100),
    ],

    'sitemap' => [
        'enabled' => env('PORTAL_CONTENT_PUBLISHING_SEO_SITEMAP_ENABLED', true),
        'schedule' => env('PORTAL_CONTENT_ADVANCED_SITEMAP_SCHEDULE', '0 2 * * *'),
        // Internal path override exists for automated tests; deployments publish the fixed public URL.
        'output_path' => public_path('sitemap.xml'),
    ],

    'media' => [
        'enabled' => env('MEDIA_GALLERY_DOWNLOADS_MEDIA_LIBRARY_ENABLED', true),
        'disk' => env('CONTENT_MEDIA_DISK', 'public'),
        'directory' => env('CONTENT_MEDIA_DIRECTORY', 'content/media'),
        'accepted_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
        'max_file_bytes' => SizeEnvironment::read('MEDIA_GALLERY_DOWNLOADS_MEDIA_LIBRARY_MAX_IMAGE_SIZE'),
        'max_width' => env('MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_IMAGE_WIDTH_PX', 12000),
        'max_height' => env('MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_IMAGE_HEIGHT_PX', 12000),
        'max_pixels' => env('MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_IMAGE_PIXELS', 40000000),
        'thumbnail_max_size' => env('MEDIA_GALLERY_DOWNLOADS_ADVANCED_MAX_THUMBNAIL_EDGE_PX', 480),
        'orphan_cleanup' => [
            'enabled' => env('MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_ENABLED', false),
            'schedule' => env('MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_SCHEDULE', '30 3 * * *'),
            'grace_seconds' => DurationEnvironment::read(
                'MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_GRACE_TIME',
                86400,
            ),
            'batch_size' => env('MEDIA_GALLERY_DOWNLOADS_ADVANCED_MEDIA_CLEANUP_BATCH_SIZE', 100),
        ],
    ],
];
