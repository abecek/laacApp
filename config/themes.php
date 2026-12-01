<?php

declare(strict_types=1);

return [
    'public' => [
        'active' => env('PORTAL_CONTENT_APPEARANCE_PUBLIC_THEME', 'main'),
        'fallback' => 'main',
        'brand_name' => env('VITE_APP_NAME'),
        'banners' => [
            'main' => env('PORTAL_CONTENT_APPEARANCE_MAIN_LOGO'),
            'harbor' => env('PORTAL_CONTENT_APPEARANCE_HARBOR_LOGO'),
        ],
    ],
];
