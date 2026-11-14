<?php

declare(strict_types=1);

namespace App\Application\GameGuild\War;

use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GuildWarAgreement;

final class GuildWarTransitions
{
    /**
     * Mutate only an already locked agreement; effects are journaled by the caller in the same transaction.
     *
     * @throws GuildActionRejectedException If side, state, deadline or snapshotted surrender rules reject the action.
     */
    public function apply(GuildWarAgreement $war, string $action, int $side, int $userId): void
    {
        if ($war->state === 'proposed') {
            $this->proposal($war, $action, $side, $userId);

            return;
        }
        if ($war->state !== 'active' || $war->bridge_operation_id !== null || $war->started_at === null) {
            throw new GuildActionRejectedException('This war action is not currently available.');
        }
        match ($action) {
            'peace' => $this->peace($war, $side),
            'accept_peace' => $this->acceptPeace($war, $side),
            'reject_peace', 'withdraw_peace' => $this->clearPeace($war, $action, $side),
            'surrender' => $this->surrender($war, $side),
            default => throw new GuildActionRejectedException('This war action is not currently available.'),
        };
    }

    /** @throws GuildActionRejectedException If the proposal expired or the actor is not the required side. */
    private function proposal(GuildWarAgreement $war, string $action, int $side, int $userId): void
    {
        if ($war->expires_at->lte(now())) {
            throw new GuildActionRejectedException('This war proposal has expired.');
        }
        if ($action === 'accept' && $side === 2) {
            $war->fill(['state' => 'scheduled', 'scheduled_at' => now(), 'accepted_by' => $userId]);

            return;
        }
        if (($action === 'reject' && $side === 2) || ($action === 'withdraw' && $side === 1)) {
            $war->fill(['state' => $action === 'reject' ? 'rejected' : 'withdrawn', 'active_pair' => null]);

            return;
        }
        throw new GuildActionRejectedException('This war action is not currently available.');
    }

    /** @throws GuildActionRejectedException If an unexpired peace proposal is already awaiting the other side. */
    private function peace(GuildWarAgreement $war, int $side): void
    {
        if ($war->peace_by !== null && $war->peace_expires_at?->isFuture()) {
            throw new GuildActionRejectedException('A peace proposal is already pending.');
        }
        $war->fill(['peace_by' => $side,
            'peace_expires_at' => now()->addHours((int) $war->terms['peace_ttl_hours'])]);
    }

    /** @throws GuildActionRejectedException If the other side has not proposed a still-valid peace. */
    private function acceptPeace(GuildWarAgreement $war, int $side): void
    {
        if ($war->peace_by === null || $war->peace_by === $side || ! $war->peace_expires_at?->isFuture()) {
            throw new GuildActionRejectedException('No valid peace proposal is available.');
        }
        $war->fill(['state' => 'end_pending', 'pending_result' => ['outcome' => 'draw', 'reason' => 'peace']]);
    }

    /** @throws GuildActionRejectedException If the actor cannot dismiss the selected peace proposal. */
    private function clearPeace(GuildWarAgreement $war, string $action, int $side): void
    {
        if ($war->peace_by === null || (($action === 'withdraw_peace') !== ($war->peace_by === $side))) {
            throw new GuildActionRejectedException('No valid peace proposal is available.');
        }
        $war->fill(['peace_by' => null, 'peace_expires_at' => null]);
    }

    /** @throws GuildActionRejectedException If the configured side or minimum active-war duration rejects surrender. */
    private function surrender(GuildWarAgreement $war, int $side): void
    {
        $policy = $war->terms['surrender_sides'];
        if (($policy !== 'both' && $policy !== ($side === 1 ? 'aggressor' : 'defender'))
            || $war->started_at->copy()->addDays((int) $war->terms['surrender_after_days'])->isFuture()) {
            throw new GuildActionRejectedException('Surrender is not available under this war agreement yet.');
        }
        $war->fill(['state' => 'end_pending', 'pending_result' => [
            'outcome' => $side === 1 ? 'two' : 'one', 'reason' => 'surrender',
        ]]);
    }
}
