<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Domain\Account\PublicNicknameFormatPolicy;
use App\Domain\GameAccount\GameAccountReconstructionDecision;
use App\Domain\GameAccount\GameAccountReconstructionPolicy;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;

/** Resolve current LAAC-side facts and apply the shared reconstruction eligibility policy. */
final readonly class ReconstructionEligibility
{
    public function __construct(
        private GameAccountReconstructionPolicy $policy,
        private PublicNicknameFormatPolicy $nicknameFormat,
    ) {}

    public function evaluate(GameAccountReconstruction $record): GameAccountReconstructionDecision
    {
        $duplicateEmailGroup = $record->email_normalized !== null
            && GameAccountReconstruction::query()
                ->where('server_key', $record->server_key)
                ->where('email_normalized', $record->email_normalized)
                ->where('id', '!=', $record->getKey())
                ->where('status', '!=', GameAccountReconstructionStatus::Revoked->value)
                ->exists();

        return $this->policy->classify(
            alreadyLinked: UserGameAccountLink::query()
                ->where('server_key', $record->server_key)
                ->where('external_account_id', $record->external_account_id)
                ->exists(),
            privileged: $record->privileged,
            hasUsableEmail: $record->email_normalized !== null,
            duplicateEmailGroup: $duplicateEmailGroup,
            emailTaken: $record->email_normalized !== null
                && $this->userExists('email', $record->email_normalized),
            nicknameValid: $this->nicknameFormat->isValid($record->account_name),
            nicknameTaken: $this->userExists('nickname', $record->account_name_normalized),
        );
    }

    /** Compare case-insensitively because historical identities were not normalized before storage. */
    private function userExists(string $column, string $normalizedValue): bool
    {
        return User::query()
            ->whereRaw("LOWER({$column}) = ?", [$normalizedValue])
            ->exists();
    }
}
