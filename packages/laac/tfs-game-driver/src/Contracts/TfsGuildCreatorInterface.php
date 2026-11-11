<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameGuild\Data\GuildCreationData;
use App\Domain\GameGuild\GuildActionRejectedException;
use Illuminate\Database\Connection;
use Illuminate\Database\MultipleRecordsFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordsNotFoundException;
use PDOException;
use Throwable;

interface TfsGuildCreatorInterface
{
    /**
     * Inspect eligibility without a transaction, locks, journals or source mutations.
     *
     * @throws GuildActionRejectedException If current source requirements are not met.
     * @throws QueryException If eligibility cannot be read.
     */
    public function assertEligible(Connection $connection, GuildCreationData $request): void;

    /**
     * Write only a new guild for an eligible offline source character; never overwrite cached existing guild state.
     *
     * @throws GuildActionRejectedException If eligibility changed before writing.
     * @throws QueryException If the commit outcome is not confirmed.
     * @throws RecordsNotFoundException If the required source leader rank is absent.
     * @throws MultipleRecordsFoundException If source leader ranks are ambiguous.
     * @throws PDOException If the source transaction cannot begin, commit or roll back.
     * @throws Throwable If a profile transaction lifecycle listener propagates another failure.
     */
    public function create(Connection $connection, GuildCreationData $request): string;
}
