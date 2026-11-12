<?php

declare(strict_types=1);

namespace App\Domain\GameBan;

/** Pure requested-transition rules shared by direct and engine-bridge ban writers. */
final readonly class GameBanTransitionPolicy
{
    /**
     * Never replace an expired row, extend a ban or replace the original details while shortening it.
     *
     * @throws GameBanConflictException If the requested transition, moderator or expiry is invalid.
     */
    public function desired(
        GameBanAction $action,
        GameBanIdentity $identity,
        string $reason,
        ?GameBanRecord $before,
        ?int $expiresAt,
        int $timestamp,
        ?string $moderator,
    ): ?GameBanRecord {
        if ($action === GameBanAction::Impose) {
            return $this->newBan($identity, $reason, $before, $expiresAt, $timestamp, $moderator);
        }
        if ($before === null || ! $before->isActiveAt($timestamp)) {
            throw new GameBanConflictException('Only an active game ban can be shortened or lifted.');
        }
        if ($action === GameBanAction::Lift) {
            return null;
        }
        if ($expiresAt === null || $expiresAt <= $timestamp
            || ($before->expiresAt !== 0 && $expiresAt >= $before->expiresAt)) {
            throw new GameBanConflictException(
                'The new expiry must be in the future and earlier than the current expiry.');
        }

        return new GameBanRecord(
            $before->accountId, $before->reason, $before->bannedAt, $expiresAt, $before->moderatorId);
    }

    /** @throws GameBanConflictException If insertion would replace an existing row or use invalid expiry/moderator. */
    private function newBan(
        GameBanIdentity $identity,
        string $reason,
        ?GameBanRecord $before,
        ?int $expiresAt,
        int $timestamp,
        ?string $moderator,
    ): GameBanRecord {
        if ($before !== null || $moderator === null || $expiresAt === null
            || ($expiresAt !== 0 && $expiresAt <= $timestamp)) {
            throw new GameBanConflictException('A new ban requires no existing row and a future or permanent expiry.');
        }

        return new GameBanRecord($identity->accountId, $reason, $timestamp, $expiresAt, $moderator);
    }
}
