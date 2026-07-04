<?php

declare(strict_types=1);

namespace App\Application\Consent;

use App\Application\Consent\Data\RequiredAgreementData;
use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use App\Models\Consent\Agreement;
use App\Models\Consent\AgreementVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

class RequiredAgreementResolver
{
    /**
     * Resolve all currently required agreement versions that authenticated users must accept.
     *
     * @return list<RequiredAgreementData>
     */
    public function currentRequiredVersions(): array
    {
        return array_map(
            fn (AgreementVersion $agreementVersion): RequiredAgreementData => (
                $this->agreementData($agreementVersion)
            ),
            $this->currentRequiredVersionModels(),
        );
    }

    /**
     * Resolve IDs for the current versions required during registration acceptance.
     *
     * @return list<int>
     */
    public function currentRequiredVersionIds(): array
    {
        return array_map(
            static fn (AgreementVersion $agreementVersion): int => (int) $agreementVersion->id,
            $this->currentRequiredVersionModels(),
        );
    }

    /**
     * Resolve the current required version for a known agreement key, such as Server Rules.
     */
    public function currentVersionForKey(string $agreementKey): ?RequiredAgreementData
    {
        foreach ($this->currentRequiredVersionModels() as $agreementVersion) {
            if ($agreementVersion->agreement->key === $agreementKey) {
                return $this->agreementData($agreementVersion);
            }
        }

        return null;
    }

    /**
     * Resolve required agreement versions that have not yet been accepted by the given user.
     *
     * @return list<RequiredAgreementData>
     */
    public function missingForUser(User $user): array
    {
        return array_map(
            fn (AgreementVersion $agreementVersion): RequiredAgreementData => (
                $this->agreementData($agreementVersion)
            ),
            $this->missingRequiredVersionModelsForUser($user),
        );
    }

    /**
     * Check whether an authenticated user must accept at least one newer required agreement.
     */
    public function hasMissingForUser(User $user): bool
    {
        return $this->missingRequiredVersionModelsForUser($user) !== [];
    }

    /**
     * Expose missing agreement models for write actions that need IDs when storing acceptances.
     *
     * @return list<AgreementVersion>
     */
    public function missingRequiredVersionModelsForUser(User $user): array
    {
        $acceptedVersionIds = $user->agreementAcceptances()
            ->pluck('agreement_version_id')
            ->map(static fn (mixed $agreementVersionId): int => (int) $agreementVersionId)
            ->all();

        return array_values(array_filter(
            $this->currentRequiredVersionModels(),
            static fn (AgreementVersion $agreementVersion): bool => (
                ! in_array((int) $agreementVersion->id, $acceptedVersionIds, true)
            ),
        ));
    }

    /**
     * Expose current required models for write actions that need agreement IDs when storing acceptances.
     *
     * @return list<AgreementVersion>
     */
    public function currentRequiredVersionModels(): array
    {
        $agreements = Agreement::query()
            ->where('requirement', AgreementRequirement::Required->value)
            ->where('status', AgreementStatus::Active->value)
            ->with([
                'versions' => function (Relation $versionsQuery): void {
                    $versionsQuery
                        ->where('status', AgreementStatus::Active->value)
                        ->where(function (Builder $publishedQuery): void {
                            $publishedQuery
                                ->whereNull('published_at')
                                ->orWhere('published_at', '<=', now());
                        })
                        ->orderByDesc('published_at')
                        ->orderByDesc('id');
                },
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $currentVersions = [];

        foreach ($agreements as $agreement) {
            $currentVersion = $agreement->versions->first();

            if ($currentVersion instanceof AgreementVersion) {
                $currentVersions[] = $currentVersion;
            }
        }

        return $currentVersions;
    }

    /**
     * Convert the current agreement version model into a read-only payload safe for Blade views.
     */
    private function agreementData(AgreementVersion $agreementVersion): RequiredAgreementData
    {
        /** @var Agreement $agreement */
        $agreement = $agreementVersion->agreement;

        return new RequiredAgreementData(
            (int) $agreement->id,
            (int) $agreementVersion->id,
            (string) $agreement->key,
            (string) $agreementVersion->title,
            (string) $agreementVersion->version,
            (string) $agreementVersion->body,
        );
    }
}
