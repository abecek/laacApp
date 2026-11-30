<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'enabled' => (bool) env('MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_ENABLED', false),
    'sidebar_enabled' => (bool) env('MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_ENABLED', true),
    'sidebar_autoplay_seconds' => max(0, (int) DurationEnvironment::read(
        'MEDIA_GALLERY_DOWNLOADS_PUBLIC_GALLERY_SIDEBAR_AUTOPLAY_TIME',
        5,
    )),
];
