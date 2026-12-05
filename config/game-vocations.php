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

$profiles = [];
foreach (['nekiro-1.5-8.6', 'tfs-1.4.2', 'tfs-1.6', 'tfs-0.4'] as $profile) {
    $profiles[$profile] = [
        'catalog_path' => storage_path('app/private/game-drivers/tfs/'.$profile.'/vocations.xml'),
        'public_aliases' => $aliases,
    ];
}

return ['profiles' => $profiles];
