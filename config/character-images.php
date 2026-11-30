<?php

declare(strict_types=1);

use App\Application\Settings\SizeEnvironment;

return [
    'enabled' => env('GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_ENABLED', true),
    'avatar_size' => env('GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_AVATAR_EDGE_PX', 64),
    'avatar_max_bytes' => SizeEnvironment::read('GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_AVATAR_MAX_SIZE'),
    'background_width' => env('GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_BACKGROUND_MAX_WIDTH_PX', 326),
    'background_height' => env('GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_BACKGROUND_MAX_HEIGHT_PX', 150),
    'background_max_bytes' => SizeEnvironment::read('GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_BACKGROUND_MAX_SIZE'),
    'allowed_formats' => env('GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_ALLOWED_FORMATS', 'png,jpeg,webp'),
    'requests_per_minute' => env('GAME_ACCOUNTS_CHARACTERS_ADVANCED_PROFILE_IMAGE_UPLOADS_PER_MINUTE', 10),
    // Files are private. A controller checks current ownership/public visibility on every request.
    'disk' => 'local',
    'directory' => 'character-images',
    'cleanup_grace_seconds' => 3600,
];
