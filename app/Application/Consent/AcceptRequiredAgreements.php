<?php

declare(strict_types=1);

namespace App\Application\Consent;

use App\Application\Account\AccountActivityLogger;
use App\Models\Consent\AgreementVersion;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;

class AcceptRequiredAgreements
{
    /**
     * Persist required agreement acceptances in the app database audit table.
     */
    public function __construct(
        private readonly RequiredAgreementResolver $agreementResolver,
        private readonly DatabaseManager $databaseManager,
        private readonly AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Store acceptances for all currently required versions after validating the submitted version IDs.
     *
     * @param  array<int, mixed>  $submittedVersionIds
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function accept(
        User $user,
        array $submittedVersionIds,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        $acceptedIds = $this->normalizeSubmittedVersionIds($submittedVersionIds);
        $missingVersions = $this->agreementResolver->missingRequiredVersionModelsForUser($user);

        foreach ($missingVersions as $agreementVersion) {
            if (! in_array((int) $agreementVersion->id, $acceptedIds, true)) {
                throw ValidationException::withMessages([
                    'agreement_versions' => 'Please accept all required agreements.',
                ]);
            }
        }

        $this->databaseManager->connection('app')->transaction(function () use (
            $user,
            $ipAddress,
            $userAgent,
            $missingVersions,
        ): void {
            foreach ($missingVersions as $agreementVersion) {
                $user->agreementAcceptances()->updateOrCreate(
                    [
                        'agreement_version_id' => (int) $agreementVersion->id,
                    ],
                    [
                        'agreement_id' => (int) $agreementVersion->agreement_id,
                        'accepted_at' => now(),
                        'ip_address' => $ipAddress,
                        'user_agent' => $userAgent,
                    ],
                );
            }
        });

        if ($missingVersions !== []) {
            $this->accountLogger->requiredAgreementsAccepted(
                $user,
                array_map(
                    static fn (AgreementVersion $agreementVersion): int => (int) $agreementVersion->id,
                    $missingVersions,
                ),
            );
        }
    }

    /**
     * Store every current required agreement as accepted for registration flows with one global checkbox.
     */
    public function acceptCurrentRequiredForRegistration(User $user, ?string $ipAddress, ?string $userAgent): void
    {
        $this->accept($user, $this->agreementResolver->currentRequiredVersionIds(), $ipAddress, $userAgent);
    }

    /**
     * Cast submitted checkbox values to unique positive integer IDs before comparing them to current versions.
     *
     * @param  array<int, mixed>  $submittedVersionIds
     * @return list<int>
     */
    private function normalizeSubmittedVersionIds(array $submittedVersionIds): array
    {
        $normalizedIds = [];

        foreach ($submittedVersionIds as $submittedId) {
            $normalizedId = (int) $submittedId;

            if ($normalizedId > 0) {
                $normalizedIds[] = $normalizedId;
            }
        }

        return array_values(array_unique($normalizedIds));
    }
}
