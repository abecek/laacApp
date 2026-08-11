<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

/**
 * Bounded counters describing one reconstruction import sweep.
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList")
 */
final readonly class GameAccountImportResult
{
    public function __construct(
        public int $read,
        public int $created,
        public int $refreshed,
        public int $skippedTerminal,
        public int $skippedLinkSent,
        public int $ready,
        public int $conflicts,
        public int $noContact,
        public int $excluded,
        public int $skippedExistingUser,
        public int $skippedAlreadyLinked,
        public bool $dryRun,
        public int $durationMs,
    ) {}

    /** Total records an operator still has to look at before delivery can be enabled. */
    public function requiresAttention(): int
    {
        return $this->conflicts + $this->noContact;
    }
}
