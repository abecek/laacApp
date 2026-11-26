<?php

declare(strict_types=1);

return [
    'max_file_bytes' => env('DOWNLOADS_MAX_FILE_BYTES', 1_073_741_824),
    'keep_older_releases' => env('DOWNLOADS_KEEP_OLDER_RELEASES', true),
    'root' => env('DOWNLOADS_STORAGE_ROOT', storage_path('app/private/downloads')),
    'nginx_acceleration' => env('DOWNLOADS_NGINX_ACCELERATION', false),
    'api_auth' => env('DOWNLOADS_API_AUTH', false),
];
