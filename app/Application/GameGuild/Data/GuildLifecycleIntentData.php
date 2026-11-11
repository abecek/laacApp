<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Data;

final readonly class GuildLifecycleIntentData
{
    /** @param array<string, mixed> $evidence Source ban identity and immutable authority observations. */
    public function __construct(
        public string $action,
        public string $mode,
        public ?string $targetId = null,
        public ?int $userId = null,
        public ?int $adminId = null,
        public ?string $reason = null,
        public array $evidence = [],
        public ?string $eventKey = null,
    ) {}
}
