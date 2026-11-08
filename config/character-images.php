<?php

declare(strict_types=1);

return [
    'enabled' => env('CHARACTER_IMAGES_ENABLED', true),
    'avatar_size' => env('CHARACTER_AVATAR_SIZE', 64),
    'avatar_max_kb' => env('CHARACTER_AVATAR_MAX_KB', 256),
    'background_width' => env('CHARACTER_BACKGROUND_MAX_WIDTH', 326),
    'background_height' => env('CHARACTER_BACKGROUND_MAX_HEIGHT', 150),
    'background_max_kb' => env('CHARACTER_BACKGROUND_MAX_KB', 1024),
    'allowed_formats' => env('CHARACTER_IMAGES_FORMATS', 'png,jpeg,webp'),
    'requests_per_minute' => env('CHARACTER_IMAGES_REQUESTS_PER_MINUTE', 10),
    // Files are private. A controller checks current ownership/public visibility on every request.
    'disk' => 'local',
    'directory' => 'character-images',
    'cleanup_grace_seconds' => 3600,
];
