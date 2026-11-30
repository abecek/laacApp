<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'enabled' => env('GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_ENABLED', true),
    'delay_hours' => DurationEnvironment::read(
        'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_DELAY_TIME',
        168,
    ),
    'requests_per_minute' => 3,
    'batch_size' => 100,
    'schedule' => '* * * * *',
];
