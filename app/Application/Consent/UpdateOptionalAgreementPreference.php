<?php

declare(strict_types=1);

namespace App\Application\Consent;

use App\Application\Account\AccountActivityLogger;
use App\Models\Consent\Agreement;
use App\Models\Consent\AgreementVersion;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateOptionalAgreementPreference
{
    /**
     * Update only server-selected current optional agreement versions.
     */
    public function __construct(
        private readonly RequiredAgreementResolver $agreementResolver,
        private readonly DatabaseManager $databaseManager,
        private readonly AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Store the user's current optional preference and preserve acceptance audit history when enabled.
     *
     * @throws ValidationException
     * @throws Throwable
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function update(User $user, int $agreementVersionId, bool $isAccepted): void
    {
        $agreementVersion = $this->currentOptionalVersion($agreementVersionId);

        if ($agreementVersion === null) {
            throw ValidationException::withMessages([
                'agreement_version' => __('Only current optional agreements can be changed.'),
            ]);
        }

        /** @var Agreement $agreement */
        $agreement = $agreementVersion->agreement;

        $this->databaseManager->connection('app')->transaction(
            function () use ($agreement, $agreementVersion, $isAccepted, $user): void {
                $user->agreementPreferences()->updateOrCreate(
                    [
                        'agreement_version_id' => (int) $agreementVersion->id,
                    ],
                    [
                        'agreement_id' => (int) $agreement->id,
                        'is_accepted' => $isAccepted,
                        'changed_at' => now(),
                    ],
                );

                if ($isAccepted) {
                    $this->storeAcceptanceAudit($user, $agreementVersion);
                }
            },
        );

        $this->accountLogger->optionalAgreementPreferenceUpdated(
            $user,
            (string) $agreement->key,
            (int) $agreement->id,
            (int) $agreementVersion->id,
            $isAccepted,
        );
    }

    /**
     * Resolve a submitted version ID only when it matches a current optional agreement version.
     */
    private function currentOptionalVersion(int $agreementVersionId): ?AgreementVersion
    {
        foreach ($this->agreementResolver->currentOptionalVersionModels() as $agreementVersion) {
            if ((int) $agreementVersion->id === $agreementVersionId) {
                return $agreementVersion;
            }
        }

        return null;
    }

    /**
     * Preserve the first positive optional consent as immutable history without deleting it later.
     */
    private function storeAcceptanceAudit(User $user, AgreementVersion $agreementVersion): void
    {
        $user->agreementAcceptances()->updateOrCreate(
            [
                'agreement_version_id' => (int) $agreementVersion->id,
            ],
            [
                'agreement_id' => (int) $agreementVersion->agreement_id,
                'accepted_at' => now(),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ],
        );
    }
}
