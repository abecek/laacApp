<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;

return [
    'duration_days' => DurationEnvironment::read('GUILDS_WARS_WARS_ALLOWED_DURATIONS_TIME', '1,3,7,14'),
    'frag_limits' => env('GUILDS_WARS_WARS_ALLOWED_FRAG_LIMITS', '25,50,100,200'),
    'default_duration_days' => DurationEnvironment::read('GUILDS_WARS_WARS_DEFAULT_DURATION_TIME', 7),
    'default_frag_limit' => env('GUILDS_WARS_WARS_DEFAULT_FRAG_LIMIT', 100),
    'proposal_ttl_hours' => DurationEnvironment::read('GUILDS_WARS_WARS_PROPOSAL_TTL_TIME', 72),
    'peace_ttl_hours' => DurationEnvironment::read('GUILDS_WARS_WARS_PEACE_PROPOSAL_TTL_TIME', 24),
    'unilateral_enabled' => env('GUILDS_WARS_WARS_UNILATERAL_DECLARATION_ENABLED', false),
    'unilateral_notice_minutes' => DurationEnvironment::read('GUILDS_WARS_WARS_UNILATERAL_NOTICE_TIME', 1440),
    'surrender_after_days' => DurationEnvironment::read('GUILDS_WARS_WARS_SURRENDER_WAITING_TIME', 1),
    'surrender_sides' => env('GUILDS_WARS_WARS_SURRENDER_ALLOWED_SIDES', 'both'),
];
