<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('PUBLIC_GALLERY_ENABLED', false),
    'sidebar_enabled' => (bool) env('PUBLIC_GALLERY_SIDEBAR_ENABLED', true),
    'sidebar_autoplay_seconds' => max(0, (int) env('PUBLIC_GALLERY_SIDEBAR_AUTOPLAY_SECONDS', 5)),
];
