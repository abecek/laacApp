<?php

declare(strict_types=1);

namespace App\Domain\GameBan\Contracts;

use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanHistoryRecord;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBan\GameBanSourceFailureException;

interface GameBanSourceInterface
{
    /**
     * @return list<GameBanHistoryRecord> At most limit plus one archived rows.
     *
     * @throws GameBanSourceFailureException If the complete bounded history cannot be read.
     */
    public function readAccountBanHistory(int $limit): array;

    /**
     * @return list<GameBanRecord> At most limit plus one active rows.
     *
     * @throws GameBanSourceFailureException If the authoritative snapshot cannot be read completely.
     */
    public function readAccountBans(int $timestamp, int $limit): array;

    /**
     * Read even an expired row so reconciliation can distinguish it from an absent row.
     *
     * @throws GameBanSourceFailureException If the authoritative row cannot be read.
     */
    public function readAccountBan(string $accountId): ?GameBanRecord;

    /**
     * Read the exact engine identity without credentials.
     *
     * @throws GameBanSourceFailureException If the authoritative identity cannot be read.
     */
    public function readBanIdentity(string $accountId): ?GameBanIdentity;

    /**
     * Revalidate identity and expected state under a game transaction before writing.
     *
     * @throws GameBanConflictException For a known rejection without committed changes.
     * @throws GameBanSourceFailureException If the commit outcome is unknown; callers must verify, never replay.
     */
    public function writeAccountBan(
        GameBanIdentity $identity,
        ?GameBanRecord $before,
        ?GameBanRecord $after,
    ): void;
}
