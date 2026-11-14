<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Application\GameGuild\War\Contracts\GuildWarStakeHandlerInterface;
use App\Application\GameGuild\War\Data\GuildWarStakeContextData;
use App\Domain\GameGuild\GuildActionRejectedException;

final class NoGuildWarStakes implements GuildWarStakeHandlerInterface
{
    /** @throws GuildActionRejectedException If a real asset stake is requested before escrow is implemented. */
    public function reserve(GuildWarStakeContextData $context): void
    {
        $this->assertNone($context);
    }

    /** @throws GuildActionRejectedException If a persisted stake requires a real release provider. */
    public function release(GuildWarStakeContextData $context): void
    {
        $this->assertNone($context);
    }

    /** @throws GuildActionRejectedException If real assets or an unsupported settlement outcome are requested. */
    public function settle(GuildWarStakeContextData $context, string $outcome): void
    {
        $this->assertNone($context);
        if (! in_array($outcome, ['one', 'two', 'draw'], true)) {
            throw new GuildActionRejectedException('Invalid war settlement outcome.');
        }
    }

    /**
     * Fail closed: this adapter performs no item/balance mutation and must never pretend to freeze real assets.
     *
     * @throws GuildActionRejectedException If terms request anything other than the no-stake sentinel.
     */
    private function assertNone(GuildWarStakeContextData $context): void
    {
        if (($context->terms['stake'] ?? null) !== ['type' => 'none']) {
            throw new GuildActionRejectedException('Guild war asset stakes are not implemented.');
        }
    }
}
