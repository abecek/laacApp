<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War\Contracts;

use App\Application\GameGuild\War\Data\GuildWarStakeContextData;
use App\Domain\GameGuild\GuildActionRejectedException;

interface GuildWarStakeHandlerInterface
{
    /**
     * Reserve both sides' agreed assets using independently validated source authority and idempotent receipts.
     *
     * @throws GuildActionRejectedException If bilateral reservation cannot be confirmed; never silently reserve half.
     */
    public function reserve(GuildWarStakeContextData $context): void;

    /**
     * Return each side's own reservation after cancellation or an unresolved administrative end, exactly once.
     *
     * @throws GuildActionRejectedException If release requires verification.
     */
    public function release(GuildWarStakeContextData $context): void;

    /**
     * Award the whole pool to one/two; draw returns each contribution to its original side, not half of each asset.
     *
     * @throws GuildActionRejectedException If settlement cannot be confirmed or the outcome is invalid.
     */
    public function settle(GuildWarStakeContextData $context, string $outcome): void;
}
