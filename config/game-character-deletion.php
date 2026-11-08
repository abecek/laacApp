<?php

declare(strict_types=1);

return [
    'enabled' => env('GAME_CHARACTER_DELETION_ENABLED', true),
    'delay_days' => env('GAME_CHARACTER_DELETION_DELAY_DAYS', 7),
    'requests_per_minute' => 3,
    'batch_size' => 100,
    'schedule' => '* * * * *',
];
