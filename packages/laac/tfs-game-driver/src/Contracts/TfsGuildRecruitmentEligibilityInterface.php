<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameGuild\Data\GuildRecruitmentRequirementsData;
use App\Domain\GameGuild\GuildActionRejectedException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;

interface TfsGuildRecruitmentEligibilityInterface
{
    /**
     * Apply profile-specific read-only candidate requirements before recording portal consent.
     *
     * @throws GuildActionRejectedException If the current candidate/account fails recruitment requirements.
     * @throws QueryException If current source data cannot be read.
     */
    public function assertEligible(Connection $connection, GuildRecruitmentRequirementsData $requirements): void;
}
