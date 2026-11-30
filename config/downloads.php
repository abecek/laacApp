<?php

declare(strict_types=1);

use App\Application\Settings\SizeEnvironment;

return [
    'max_file_bytes' => SizeEnvironment::read('MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_MAX_PACKAGE_SIZE', 1_073_741_824),
    'keep_older_releases' => env('MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_KEEP_OLDER_RELEASES', true),
    'root' => env('DOWNLOADS_STORAGE_ROOT', storage_path('app/private/downloads')),
    'nginx_acceleration' => env('DOWNLOADS_NGINX_ACCELERATION', false),
    'api_auth' => env('MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_API_TOKEN_REQUIRED', false),
];
