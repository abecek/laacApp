<?php

declare(strict_types=1);

return [
    'public' => [
        'homepage_news_limit' => env('CONTENT_HOMEPAGE_NEWS_LIMIT', 5),
        'homepage_featured_body_limit' => env('CONTENT_HOMEPAGE_FEATURED_BODY_LIMIT', 600),
        'news_per_page' => env('CONTENT_NEWS_PER_PAGE', 10),
        'changelog_per_page' => env('CONTENT_CHANGELOG_PER_PAGE', 10),
    ],
];
