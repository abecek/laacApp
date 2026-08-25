<?php

declare(strict_types=1);

$aliases = [];

foreach (explode(',', (string) env('TFS_PUBLIC_VOCATION_ALIASES', '')) as $mapping) {
    $mapping = trim($mapping);

    if ($mapping === '') {
        continue;
    }

    $parts = array_map('trim', explode(':', $mapping, 2));

    if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
        $aliases[$parts[0]] = $parts[1];
    } else {
        $aliases[$mapping] = null;
    }
}

return [
    'profiles' => [
        'nekiro-1.5-8.6' => [
            'catalog_path' => storage_path(
                'app/private/game-drivers/tfs/nekiro-1.5-8.6/vocations.xml',
            ),
            // Optional source ID => public target ID mappings, for example "20:12,21:12".
            'public_aliases' => $aliases,
        ],
    ],
];
