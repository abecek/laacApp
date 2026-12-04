<?php

declare(strict_types=1);

return [
    // Installation-specific configuration published from the TFS package; these values override its defaults.
    // Refresh the configuration cache after changes. Do not use vendor:publish --force on customized files.

    // 'json': use json_path; 'database': use database_templates. The two sources are not combined.
    'mode' => 'json',

    // The bundled starter template creates characters without a vocation.
    // In JSON mode, storage and spells come from the catalog.
    'json_path' => base_path('packages/laac/tfs-game-driver/resources/character-templates.no-vocation.example.json'),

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
