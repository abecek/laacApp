<?php

declare(strict_types=1);

return [
    'enabled' => env('GAME_CHARACTER_CREATION_ENABLED', false),
    'maximum_per_account' => env('GAME_CHARACTER_CREATION_MAXIMUM_PER_ACCOUNT', 10),
    'requests_per_minute' => 3,
    // Minimum counts letters only; maximum counts the complete name, including internal spaces.
    // Match the maximum to the target engine/client. Words require 3 letters; at most 4 spaces are allowed.
    'name_minimum_letters' => env('GAME_CHARACTER_CREATION_NAME_MINIMUM_LETTERS', 4),
    'name_maximum_length' => env('GAME_CHARACTER_CREATION_NAME_MAXIMUM_LENGTH', 29),
    // Literal, case-insensitive substrings blocked anywhere in a name (not regexes or word-only matches).
    // Comma-separated terms; an empty environment value disables the list. Invalid terms fail validation.
    'name_forbidden_fragments' => (static function (): array {
        $fragments = (string) env('GAME_CHARACTER_CREATION_NAME_FORBIDDEN_FRAGMENTS', 'god,gamemaster,tutor,admin');

        return trim($fragments) === '' ? [] : array_map(trim(...), explode(',', $fragments));
    })(),
];
