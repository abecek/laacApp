<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Contracts;

use App\Application\GameGuild\Data\GuildRecruitmentRequirementsData;
use App\Domain\GameGuild\GuildActionRejectedException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

interface GameGuildRecruitmentEligibilityInterface
{
    /**
     * Read current candidate ownership, level and account premium without writing source data.
     * This preflight does not replace the atomic checks at admission.
     *
     * @throws GuildActionRejectedException If current requirements are not met.
     * @throws QueryException If the source cannot be read.
     * @throws InvalidArgumentException If the configured source connection is invalid.
     */
    public function assertGuildRecruitmentEligible(GuildRecruitmentRequirementsData $requirements): void;
}
