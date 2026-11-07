<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

/**
 * Decide what may happen to one observed engine account.
 *
 * The policy takes already-computed facts rather than repositories so it stays a pure function of its
 * input, remains exhaustively table-testable, and keeps rule precedence in exactly one place. The
 * caller owns the set queries that produce those facts, because only it can bound them per chunk.
 */
final class GameAccountReconstructionPolicy
{
    /**
     * Classify an observed account, applying the first matching rule.
     *
     * Precedence is deliberate. An existing link wins because the account is already in use and is not
     * a reconstruction candidate at all. Privilege is next, so an administrative account is never
     * offered even when everything else about it looks eligible. An unusable address then short-circuits
     * every remaining address rule: if the owner cannot be contacted, whether the address is shared is
     * moot. Duplicate groups are parked before the LAAC-collision check so a shared address is reported
     * as shared rather than as a collision with whichever identity happens to hold it.
     */
    public function classify(
        bool $alreadyLinked,
        bool $privileged,
        bool $hasUsableEmail,
        bool $duplicateEmailGroup,
        bool $emailTaken,
        bool $nicknameValid,
        bool $nicknameTaken,
    ): GameAccountReconstructionDecision {
        if ($alreadyLinked) {
            return $this->conflict(GameAccountReconstructionConflict::AlreadyLinked);
        }

        if ($privileged) {
            // Public email recovery can reset the TFS password. Require operator handling for elevated accounts.
            // This does not exclude their characters from bulk synchronization.
            return new GameAccountReconstructionDecision(GameAccountReconstructionStatus::Excluded);
        }

        if (! $hasUsableEmail) {
            return new GameAccountReconstructionDecision(GameAccountReconstructionStatus::NoContact);
        }

        if ($duplicateEmailGroup) {
            return $this->conflict(GameAccountReconstructionConflict::DuplicateEmail);
        }

        if ($emailTaken) {
            return $this->conflict(GameAccountReconstructionConflict::EmailTaken);
        }

        if (! $nicknameValid) {
            return $this->conflict(GameAccountReconstructionConflict::NicknameInvalid);
        }

        if ($nicknameTaken) {
            return $this->conflict(GameAccountReconstructionConflict::NicknameTaken);
        }

        return new GameAccountReconstructionDecision(GameAccountReconstructionStatus::Ready);
    }

    private function conflict(GameAccountReconstructionConflict $conflict): GameAccountReconstructionDecision
    {
        return new GameAccountReconstructionDecision(GameAccountReconstructionStatus::Conflict, $conflict);
    }
}
