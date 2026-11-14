<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameGuild\War\Contracts\GuildWarStakeHandlerInterface;
use App\Application\GameGuild\War\Data\GuildWarStakeContextData;

final class FakeGuildWarStakeHandler implements GuildWarStakeHandlerInterface
{
    /** @var list<GuildWarStakeContextData> */
    public array $reservations = [];

    /** @var list<GuildWarStakeContextData> */
    public array $releases = [];

    /** @var list<array{context: GuildWarStakeContextData, outcome: string}> */
    public array $settlements = [];

    /** Capture the bilateral reservation context without touching game assets. */
    public function reserve(GuildWarStakeContextData $context): void
    {
        $this->reservations[] = $context;
    }

    /** Capture a refund intent for assertion. */
    public function release(GuildWarStakeContextData $context): void
    {
        $this->releases[] = $context;
    }

    /** Capture the confirmed winner/draw without implementing financial behavior. */
    public function settle(GuildWarStakeContextData $context, string $outcome): void
    {
        $this->settlements[] = compact('context', 'outcome');
    }
}
