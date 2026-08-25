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
    // Optional source vocation ID => public target vocation ID mappings, for example "20:12,21:12".
    'public_aliases' => $aliases,
];
