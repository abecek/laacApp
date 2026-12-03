<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

$enabledLocales = array_values(array_filter(array_map(
    static fn (string $locale): string => strtolower(trim($locale)),
    explode(',', (string) env('PUBLIC_LOCALES', 'en,pl,br')),
)));

return [
    'enabled' => $enabledLocales,
    'default' => strtolower((string) env('PUBLIC_DEFAULT_LOCALE', 'en')),
    'fallback' => strtolower((string) env('PUBLIC_FALLBACK_LOCALE', 'en')),

    'definitions' => [
        'en' => [
            'name' => 'English',
            'short_name' => 'EN',
            'html_language' => 'en',
            'flag' => '🇬🇧',
        ],
        'pl' => [
            'name' => 'Polski',
            'short_name' => 'PL',
            'html_language' => 'pl',
            'flag' => '🇵🇱',
        ],
        'br' => [
            'name' => 'Português BR',
            'short_name' => 'BR',
            'html_language' => 'pt-BR',
            'flag' => '🇧🇷',
        ],
    ],

    'cookie' => [
        'name' => env('PUBLIC_LOCALE_COOKIE', 'laac_locale'),
        'minutes' => ((int) DurationEnvironment::read('PUBLIC_LOCALE_COOKIE_TIME', 365)) * 1440,
        'same_site' => 'lax',
    ],

    'automatic_redirect_routes' => [
        'shop.index',
        'account.purchases',
        'houses.index',
        'houses.show',
        'home',
        'server.rules',
        'news.index',
        'downloads.index',
        'gallery.index',
        'gallery.album',
        'news.show',
        'changelog.index',
        'changelog.show',
        'characters.index',
        'characters.highscores',
        'characters.deaths',
        'characters.online',
        'characters.show',
        'guilds.index',
        'guilds.show',
        'guilds.wars',
        'guilds.war',
        'pages.show',
    ],

    // Public routes are noindex by default. Add only durable, public SEO destinations here
    // and keep the routing/SEO policy documented in docs/architecture.md.
    'indexable_routes' => [
        'home',
        'server.rules',
        'news.index',
        'downloads.index',
        'gallery.index',
        'gallery.album',
        'news.show',
        'changelog.index',
        'changelog.show',
        'characters.index',
        'characters.highscores',
        'characters.deaths',
        'characters.online',
        'characters.show',
        'pages.show',
    ],
];
