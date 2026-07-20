<?php

declare(strict_types=1);

namespace App\Application\Consent;

use App\Application\Consent\Data\AgreementPreferenceItemData;
use App\Models\Consent\Agreement;
use App\Models\Consent\AgreementVersion;
use App\Models\User;

class UserAgreementPreferenceReader
{
    /**
     * Resolve current agreement versions and overlay the user's current optional preferences.
     */
    public function __construct(
        private readonly RequiredAgreementResolver $agreementResolver,
    ) {}

    /**
     * Resolve current required agreements as read-only review items for the account preferences page.
     *
     * @return list<AgreementPreferenceItemData>
     */
    public function currentRequiredForUser(User $user): array
    {
        return $this->preferenceItems($user, $this->agreementResolver->currentRequiredVersionModels());
    }

    /**
     * Resolve current optional agreements with the user's mutable preference state.
     *
     * @return list<AgreementPreferenceItemData>
     */
    public function currentOptionalForUser(User $user): array
    {
        return $this->preferenceItems($user, $this->agreementResolver->currentOptionalVersionModels());
    }

    /**
     * Convert current versions into account preference items without exposing Eloquent models to Blade.
     *
     * @param  list<AgreementVersion>  $agreementVersions
     * @return list<AgreementPreferenceItemData>
     */
    private function preferenceItems(User $user, array $agreementVersions): array
    {
        $acceptedVersionIds = $this->acceptedVersionIds($user);
        $prefsByVersionId = $this->preferencesByVersionId($user);

        return array_map(
            fn (AgreementVersion $agreementVersion): AgreementPreferenceItemData => (
                $this->preferenceItem($agreementVersion, $acceptedVersionIds, $prefsByVersionId)
            ),
            $agreementVersions,
        );
    }

    /**
     * Resolve exact accepted version IDs from the immutable acceptance audit log.
     *
     * @return list<int>
     */
    private function acceptedVersionIds(User $user): array
    {
        return $user->agreementAcceptances()
            ->pluck('agreement_version_id')
            ->map(static fn (mixed $agreementVersionId): int => (int) $agreementVersionId)
            ->all();
    }

    /**
     * Resolve current mutable preference rows by agreement version ID.
     *
     * @return array<int, bool>
     */
    private function preferencesByVersionId(User $user): array
    {
        return $user->agreementPreferences()
            ->pluck('is_accepted', 'agreement_version_id')
            ->mapWithKeys(
                static fn (mixed $isAccepted, mixed $agreementVersionId): array => [
                    (int) $agreementVersionId => (bool) $isAccepted,
                ],
            )
            ->all();
    }

    /**
     * Build a preference item where explicit preferences override legacy optional acceptance audit rows.
     *
     * @param  list<int>  $acceptedVersionIds
     * @param  array<int, bool>  $prefsByVersionId
     */
    private function preferenceItem(
        AgreementVersion $agreementVersion,
        array $acceptedVersionIds,
        array $prefsByVersionId,
    ): AgreementPreferenceItemData {
        /** @var Agreement $agreement */
        $agreement = $agreementVersion->agreement;
        $content = $this->agreementResolver->dataForVersion($agreementVersion);
        $agreementVersionId = (int) $agreementVersion->id;
        $isAccepted = $prefsByVersionId[$agreementVersionId]
            ?? in_array($agreementVersionId, $acceptedVersionIds, true);

        return new AgreementPreferenceItemData(
            (int) $agreement->id,
            $agreementVersionId,
            (string) $agreement->key,
            $content->title,
            (string) $agreementVersion->version,
            $content->body,
            (string) $agreement->getRawOriginal('requirement'),
            $isAccepted,
            $content->bodyFormat,
            $content->requestedLocale,
            $content->resolvedLocale,
            $content->isFallback,
        );
    }
}
