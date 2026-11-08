<?php

declare(strict_types=1);

return [
    // Installation-specific configuration published from the TFS package; these values override its defaults.
    // Refresh the configuration cache after changes. Do not use vendor:publish --force on customized files.

    // 'json': use json_path; 'database': use database_templates. The two sources are not combined.
    'mode' => 'json',

    // This is the runtime JSON catalog. The package resources/character-templates.example.json is only
    // the initial publishing source, not a runtime fallback. Keep your actual catalog outside public/.
    // In JSON mode storage/spells come from the JSON definitions; the copy_* options below do not apply.
    // The publish tag also supplies character-templates.four-vocations.json beside the default file.
    // Select that alternative here only after adjusting town, spawn, starting equipment and optional images.
    'json_path' => storage_path('app/private/game-drivers/tfs/nekiro-1.5-8.6/character-templates.four-vocations.json'),

    // Database mode only: approved selector keys mapped to public labels and TFS players.id, not accounts.id.
    // Example: 'rook' => ['label' => 'Rook', 'player_id' => 123].
    // Samples supply stats, vocation, skills, appearance, town, spawn and complete equipment/container contents.
    // Optional description (plain text) and img_src (e.g. '/images/starters/knight.gif') drive the form preview.
    // Optional img_src_by_sex: ['female' => '/images/female.png', 'male' => '/images/male.png'] overrides img_src.
    // Supply local public 64x64 outfit files under public/; remote image URLs are rejected.
    // Keep samples offline and publicly hidden. One starter is automatic; multiple starters show radio choices.
    'database_templates' => [],

    // Database mode only: explicit player_storage keys to copy, e.g. [1000, 1001]; [] copies no storage.
    'copy_storage_keys' => [],

    // Database mode only: copy the sample's learned spells. Equipment is always copied regardless of this flag.
    'copy_spells' => false,
];
