<?php

declare(strict_types=1);

return [
    // Package defaults. vendor:publish --tag=tfs-character-creation copies this configuration to
    // config/tfs-character-creation.php; edit that published file for installation-specific settings.
    // Published application values override package defaults (refresh config cache after changing them).
    // The same publish tag copies resources/character-templates.example.json to the private json_path below.
    // It also publishes character-templates.four-vocations.json beside it as an alternative level-8 catalog.
    // To use that alternative, point json_path to it after setting its town, spawn, items and optional images.
    // The package example is a distribution template, NOT a second runtime catalog or automatic fallback.
    // Publishing preserves existing files unless --force is explicitly supplied; avoid overwriting server data.

    // Choose exactly one source:
    // 'json'     => read approved starters from json_path; ignore database_templates and copy_* options.
    // 'database' => read the configured sample players and their equipment; ignore json_path.
    'mode' => 'json',

    // Active JSON catalog in 'json' mode. Keep outside public/ and readable by the application.
    // Adjust the installed example's town/spawn/items for the real server before enabling creation.
    // JSON definitions include their own explicit storage/spells; copy_* does not filter those definitions.
    'json_path' => storage_path('app/private/game-drivers/tfs/nekiro-1.5-8.6/character-templates.json'),

    // 'database' mode only: selector key => public label + existing TFS players.id (NOT accounts.id).
    // The selected sample supplies vocation, starting stats, skills, appearance, town, position and equipment.
    // Example: 'rook' => ['label' => 'Rook', 'player_id' => 123].
    // Use dedicated offline, publicly hidden samples. These operator-owned IDs never come from the public form.
    // Optional description (plain text) and img_src (e.g. '/images/starters/knight.gif') drive the form preview.
    // Optional img_src_by_sex: ['female' => '/images/female.png', 'male' => '/images/male.png'] overrides img_src.
    // Images must be local public asset paths; supply your own 64x64 outfit files under public/.
    // One starter is selected automatically; multiple starters show radio choices.
    'database_templates' => [],

    // 'database' mode only: copy only these player_storage keys, e.g. [1000, 1001]. Empty means no storage.
    // Never indiscriminately clone completed quests, personal ownership or other account-specific state.
    'copy_storage_keys' => [],

    // 'database' mode only: whether to clone the sample's player_spells rows. Equipment is always copied.
    'copy_spells' => false,
];
