<?php

declare(strict_types=1);

namespace App\Application\Consent;

use App\Application\Account\AccountActivityLogger;
use App\Domain\Consent\AgreementRequirement;
use App\Models\Consent\AgreementVersion;
use App\Models\User;
use Illuminate\Contracts\Translation\Translator;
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
        private readonly Translator $translator,
    ) {}

    /**
     * Store acceptances for currently required registration versions and any accepted current optional versions.
     *
     * @param  array<int, mixed>  $viewedVersionIds
     * @param  array<int, mixed>  $acceptedVersionIds
     *
     * @throws ValidationException
     */
    public function acceptCurrentForRegistration(
        User $user,
        array $viewedVersionIds,
        array $acceptedVersionIds,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        $requiredVersions = $this->agreementResolver->currentRequiredVersionModels();
        $optionalVersions = $this->acceptedOptionalVersionModels($acceptedVersionIds);

        $this->assertVersionsViewedAndAccepted($requiredVersions, $viewedVersionIds, $acceptedVersionIds);
        $this->storeAcceptedVersions($user, [...$requiredVersions, ...$optionalVersions], $ipAddress, $userAgent);
    }

    /**
     * Store missing required versions for an authenticated user and any accepted current optional versions.
     *
     * @param  array<int, mixed>  $viewedVersionIds
     * @param  array<int, mixed>  $acceptedVersionIds
     *
     * @throws ValidationException
     */
    public function acceptMissingForUser(
        User $user,
        array $viewedVersionIds,
        array $acceptedVersionIds,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        $missingVersions = $this->agreementResolver->missingRequiredVersionModelsForUser($user);
        $optionalVersions = $this->acceptedOptionalVersionModels($acceptedVersionIds);

        $this->assertVersionsViewedAndAccepted($missingVersions, $viewedVersionIds, $acceptedVersionIds);
        $this->storeAcceptedVersions($user, [...$missingVersions, ...$optionalVersions], $ipAddress, $userAgent);
    }

    /**
     * Validate registration agreement interaction before provisioning or creating the public user.
     *
     * @param  array<int, mixed>  $viewedVersionIds
     * @param  array<int, mixed>  $acceptedVersionIds
     *
     * @throws ValidationException
     */
    public function assertCurrentRequiredViewedAndAccepted(array $viewedVersionIds, array $acceptedVersionIds): void
    {
        $this->assertVersionsViewedAndAccepted(
            $this->agreementResolver->currentRequiredVersionModels(),
            $viewedVersionIds,
            $acceptedVersionIds,
        );
    }

    /**
     * Ensure every server-selected required version has been both opened and accepted by the user.
     *
     * @param  list<AgreementVersion>  $requiredVersions
     * @param  array<int, mixed>  $viewedVersionIds
     * @param  array<int, mixed>  $acceptedVersionIds
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function assertVersionsViewedAndAccepted(
        array $requiredVersions,
        array $viewedVersionIds,
        array $acceptedVersionIds,
    ): void {
        $viewedIds = $this->normalizeSubmittedVersionIds($viewedVersionIds);
        $acceptedIds = $this->normalizeSubmittedVersionIds($acceptedVersionIds);

        foreach ($requiredVersions as $agreementVersion) {
            if (
                ! in_array((int) $agreementVersion->id, $viewedIds, true)
                || ! in_array((int) $agreementVersion->id, $acceptedIds, true)
            ) {
                throw ValidationException::withMessages([
                    'accepted_agreement_versions' => 'Please read and accept all required agreements.',
                ]);
            }
        }
    }

    /**
     * Store every current required agreement as accepted for registration flows with one global checkbox.
     *
     * @deprecated Use acceptCurrentForRegistration() with viewed and accepted version IDs.
     */
    public function acceptCurrentRequiredForRegistration(User $user, ?string $ipAddress, ?string $userAgent): void
    {
        $currentVersionIds = $this->agreementResolver->currentRequiredVersionIds();

        $this->acceptCurrentForRegistration($user, $currentVersionIds, $currentVersionIds, $ipAddress, $userAgent);
    }

    /**
     * Store only server-selected agreement versions so tampered request IDs cannot create acceptances.
     *
     * @param  list<AgreementVersion>  $agreementVersions
     */
    private function storeAcceptedVersions(
        User $user,
        array $agreementVersions,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        $this->databaseManager->connection('app')->transaction(function () use (
            $user,
            $ipAddress,
            $userAgent,
            $agreementVersions,
        ): void {
            foreach ($agreementVersions as $agreementVersion) {
                $user->agreementAcceptances()->updateOrCreate(
                    [
                        'agreement_version_id' => (int) $agreementVersion->id,
                    ],
                    [
                        'agreement_id' => (int) $agreementVersion->agreement_id,
                        'accepted_at' => now(),
                        'presented_locale' => $this->translator->getLocale(),
                        'ip_address' => $ipAddress,
                        'user_agent' => $userAgent,
                    ],
                );

                if ($this->isOptionalVersion($agreementVersion)) {
                    $user->agreementPreferences()->updateOrCreate(
                        [
                            'agreement_version_id' => (int) $agreementVersion->id,
                        ],
                        [
                            'agreement_id' => (int) $agreementVersion->agreement_id,
                            'is_accepted' => true,
                            'changed_at' => now(),
                        ],
                    );
                }
            }
        });

        $requiredVersions = array_values(array_filter(
            $agreementVersions,
            fn (AgreementVersion $agreementVersion): bool => ! $this->isOptionalVersion($agreementVersion),
        ));
        $optionalVersions = array_values(array_filter(
            $agreementVersions,
            fn (AgreementVersion $agreementVersion): bool => $this->isOptionalVersion($agreementVersion),
        ));

        if ($requiredVersions !== []) {
            $this->accountLogger->requiredAgreementsAccepted(
                $user,
                array_map(
                    static fn (AgreementVersion $agreementVersion): int => (int) $agreementVersion->id,
                    $requiredVersions,
                ),
            );
        }

        foreach ($optionalVersions as $agreementVersion) {
            $this->accountLogger->optionalAgreementPreferenceUpdated(
                $user,
                (string) $agreementVersion->agreement->key,
                (int) $agreementVersion->agreement_id,
                (int) $agreementVersion->id,
                true,
            );
        }
    }

    /**
     * Resolve accepted optional versions by intersecting checkbox intent with server-selected optional versions.
     *
     * @param  array<int, mixed>  $acceptedVersionIds
     * @return list<AgreementVersion>
     */
    private function acceptedOptionalVersionModels(array $acceptedVersionIds): array
    {
        $acceptedIds = $this->normalizeSubmittedVersionIds($acceptedVersionIds);

        return array_values(array_filter(
            $this->agreementResolver->currentOptionalVersionModels(),
            static fn (AgreementVersion $agreementVersion): bool => (
                in_array((int) $agreementVersion->id, $acceptedIds, true)
            ),
        ));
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

    /**
     * Detect optional agreement versions so their current preference can be stored separately from audit history.
     */
    private function isOptionalVersion(AgreementVersion $agreementVersion): bool
    {
        return $agreementVersion->agreement->getRawOriginal('requirement') === AgreementRequirement::Optional->value;
    }
}
