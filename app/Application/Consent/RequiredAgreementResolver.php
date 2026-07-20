<?php

declare(strict_types=1);

namespace App\Application\Consent;

use App\Application\Consent\Data\RequiredAgreementData;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use App\Models\Consent\Agreement;
use App\Models\Consent\AgreementVersion;
use App\Models\Consent\AgreementVersionTranslation;
use App\Models\User;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use LogicException;

/**
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class RequiredAgreementResolver
{
    public function __construct(
        private readonly PublicLocaleRegistry $locales,
        private readonly Translator $translator,
    ) {}

    /**
     * Resolve all currently required agreement versions that authenticated users must accept.
     *
     * @return list<RequiredAgreementData>
     */
    public function currentRequiredVersions(): array
    {
        return $this->agreementDataList($this->currentRequiredVersionModels());
    }

    /**
     * Resolve all currently optional agreement versions that may be accepted without blocking account access.
     *
     * @return list<RequiredAgreementData>
     */
    public function currentOptionalVersions(): array
    {
        return $this->agreementDataList($this->currentOptionalVersionModels());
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
    public function currentVersionForKey(string $agreementKey, ?string $locale = null): ?RequiredAgreementData
    {
        foreach ($this->currentVersionModels() as $agreementVersion) {
            if ($agreementVersion->agreement->key === $agreementKey) {
                return $this->dataForVersion($agreementVersion, $locale);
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
        return $this->agreementDataList($this->missingRequiredVersionModelsForUser($user));
    }

    /**
     * Resolve optional agreement versions the user has not accepted yet.
     *
     * @return list<RequiredAgreementData>
     */
    public function missingOptionalForUser(User $user): array
    {
        return $this->agreementDataList($this->missingOptionalVersionModelsForUser($user));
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
        return $this->currentVersionModelsForRequirement(AgreementRequirement::Required);
    }

    /**
     * Expose current optional models for optional acceptance flows.
     *
     * @return list<AgreementVersion>
     */
    public function currentOptionalVersionModels(): array
    {
        return $this->currentVersionModelsForRequirement(AgreementRequirement::Optional);
    }

    /**
     * Resolve optional versions whose exact version ID is absent from the user's acceptance log.
     *
     * @return list<AgreementVersion>
     */
    public function missingOptionalVersionModelsForUser(User $user): array
    {
        return $this->missingVersionModelsForUser($user, $this->currentOptionalVersionModels());
    }

    /**
     * Resolve all current versions regardless of requirement for display and known-key lookups.
     *
     * @return list<AgreementVersion>
     */
    private function currentVersionModels(): array
    {
        return [
            ...$this->currentRequiredVersionModels(),
            ...$this->currentOptionalVersionModels(),
        ];
    }

    /**
     * Resolve current active versions for agreements matching the given requirement.
     *
     * @return list<AgreementVersion>
     */
    private function currentVersionModelsForRequirement(AgreementRequirement $requirement): array
    {
        $agreements = Agreement::query()
            ->where('requirement', $requirement->value)
            ->where('status', AgreementStatus::Active->value)
            ->with([
                'versions' => function (Relation $versionsQuery): void {
                    $versionsQuery
                        ->with('translations')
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
     * Return current versions whose exact version ID is absent from the user's acceptance log.
     *
     * @param  list<AgreementVersion>  $currentVersions
     * @return list<AgreementVersion>
     */
    private function missingVersionModelsForUser(User $user, array $currentVersions): array
    {
        $acceptedVersionIds = $user->agreementAcceptances()
            ->pluck('agreement_version_id')
            ->map(static fn (mixed $agreementVersionId): int => (int) $agreementVersionId)
            ->all();

        return array_values(array_filter(
            $currentVersions,
            static fn (AgreementVersion $agreementVersion): bool => (
                ! in_array((int) $agreementVersion->id, $acceptedVersionIds, true)
            ),
        ));
    }

    /**
     * Convert agreement version models into read-only payloads safe for Blade views.
     *
     * @param  list<AgreementVersion>  $agreementVersions
     * @return list<RequiredAgreementData>
     */
    private function agreementDataList(array $agreementVersions): array
    {
        return array_map(
            fn (AgreementVersion $agreementVersion): RequiredAgreementData => (
                $this->dataForVersion($agreementVersion)
            ),
            $agreementVersions,
        );
    }

    /**
     * Convert the current agreement version model into a read-only payload safe for Blade views.
     */
    public function dataForVersion(
        AgreementVersion $agreementVersion,
        ?string $locale = null,
    ): RequiredAgreementData {
        $agreementVersion->loadMissing(['agreement', 'translations']);
        /** @var Agreement $agreement */
        $agreement = $agreementVersion->agreement;
        $requestedLocale = $this->requestedLocale($locale);
        $translation = $agreementVersion->translations->firstWhere('locale', $requestedLocale)
            ?? $agreementVersion->translations->firstWhere('locale', $agreement->base_locale)
            ?? $agreementVersion->translations->firstWhere('locale', $this->locales->fallback())
            ?? $agreementVersion->translations->first();

        if (! $translation instanceof AgreementVersionTranslation) {
            throw new LogicException("Agreement version {$agreementVersion->id} has no translations.");
        }

        return new RequiredAgreementData(
            (int) $agreement->id,
            (int) $agreementVersion->id,
            (string) $agreement->key,
            $translation->title,
            (string) $agreementVersion->version,
            $translation->body,
            (string) $agreement->getRawOriginal('requirement'),
            $translation->body_format,
            $requestedLocale,
            $translation->locale,
            $translation->locale !== $requestedLocale,
        );
    }

    /** Resolve an enabled requested locale while keeping non-HTTP callers deterministic. */
    private function requestedLocale(?string $locale): string
    {
        $requestedLocale = $locale ?? $this->translator->getLocale();

        return $this->locales->supports($requestedLocale) ? $requestedLocale : $this->locales->default();
    }
}
