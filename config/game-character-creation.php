<?php

declare(strict_types=1);

return [
    'enabled' => env('GAME_CHARACTER_CREATION_ENABLED', false),
    'maximum_per_account' => 10,
    'requests_per_minute' => 3,
    // Minimum counts letters only; maximum counts the complete name, including internal spaces.
    // Match the maximum to the target engine/client. Words require 3 letters; at most 4 spaces are allowed.
    'name_minimum_letters' => 4,
    'name_maximum_length' => 29,
    // Literal, case-insensitive substrings blocked anywhere in a name (not regexes or word-only matches).
    // Edit this list and refresh config cache; no application-code change is needed. [] disables this list.
    'name_forbidden_fragments' => ['god', 'gamemaster', 'tutor', 'admin'],
];
