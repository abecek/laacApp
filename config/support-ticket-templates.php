<?php

declare(strict_types=1);

use App\Application\Support\Templates\CharacterDeletionTicketTemplate;
use App\Application\Support\Templates\GuildLeadershipTicketTemplate;

// Register trusted implementations only. URL parameters select a key, never an arbitrary class or ticket content.
return [
    'character-deletion' => CharacterDeletionTicketTemplate::class,
    'guild-leadership' => GuildLeadershipTicketTemplate::class,
];
