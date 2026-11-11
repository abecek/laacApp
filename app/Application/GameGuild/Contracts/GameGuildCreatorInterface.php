<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Contracts;

use App\Application\GameGuild\Data\GuildCreationData;
use App\Domain\GameGuild\GuildActionRejectedException;
use Illuminate\Database\MultipleRecordsFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordsNotFoundException;
use InvalidArgumentException;
use PDOException;
use Throwable;

interface GameGuildCreatorInterface
{
    /**
     * Read-only preview of current source requirements; creation must repeat these checks under source locks.
     *
     * @throws GuildActionRejectedException If this source character/account is not eligible.
     * @throws QueryException If source eligibility cannot be read.
     * @throws InvalidArgumentException If the configured source connection is invalid.
     */
    public function assertGuildCreationEligible(GuildCreationData $request): void;

    /**
     * Create guild/default ranks/leader membership atomically, rechecking all source requirements under locks.
     *
     * @throws GuildActionRejectedException If current source state rejects creation before any commit.
     * @throws QueryException If the game write cannot be confirmed; callers must verify instead of replaying.
     * @throws RecordsNotFoundException If the required source leader rank is absent.
     * @throws MultipleRecordsFoundException If source leader ranks are ambiguous.
     * @throws PDOException If the source transaction cannot begin, commit or roll back.
     * @throws Throwable If the profile propagates a transaction lifecycle failure with an unconfirmed write outcome.
     */
    public function createGuild(GuildCreationData $request): string;
}
