<?php

declare(strict_types=1);

namespace App\Application\Consent;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Content\ContentHtmlSanitizer;
use App\Application\Content\Rules\AllowedContentHtml;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Consent\AgreementStatus;
use App\Domain\Content\ContentBodyFormat;
use App\Models\AdminUser;
use App\Models\Consent\Agreement;
use App\Models\Consent\AgreementVersion;
use App\Models\Consent\AgreementVersionTranslation;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class AgreementVersionEditor
{
    public function __construct(
        private Factory $validator,
        private DatabaseManager $database,
        private PublicLocaleRegistry $locales,
        private ContentHtmlSanitizer $sanitizer,
        private AllowedContentHtml $allowedHtml,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
    ) {}

    /**
     * Persist a new or existing version and require elevated permission for published content.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    public function save(AdminUser $actor, ?AgreementVersion $version, array $data): AgreementVersion
    {
        $this->assertPermission($actor, $this->savePermission($version));
        $validated = $this->validate($data, $version);
        $agreement = Agreement::query()->findOrFail($validated['agreement_id']);
        $this->assertBaseTranslationExists($agreement, $validated['translations']);

        /** @var AgreementVersion $saved */
        $saved = $this->database->connection('app')->transaction(function () use (
            $version,
            $agreement,
            $validated,
        ): AgreementVersion {
            if ($version === null) {
                $version = new AgreementVersion;
                $version->forceFill([
                    'agreement_id' => $agreement->getKey(),
                    'version' => trim($validated['version']),
                    'status' => AgreementStatus::Inactive,
                    'published_at' => null,
                ])->save();
            }

            $keptLocales = [];

            foreach ($validated['translations'] as $locale => $translationData) {
                if (! $this->translationHasContent($translationData)) {
                    continue;
                }

                $keptLocales[] = $locale;
                $version->translations()->updateOrCreate(
                    ['locale' => $locale],
                    [
                        'title' => trim($translationData['title']),
                        'body' => $this->sanitizer->sanitize($translationData['body']) ?? '',
                        'body_format' => ContentBodyFormat::Html,
                    ],
                );
            }

            $version->translations()->whereNotIn('locale', $keptLocales)->delete();
            $version->touch();
            $agreement->touch();

            return $version->fresh(['agreement', 'translations']) ?? $version;
        });

        $this->activity->record(
            $actor,
            $version === null
                ? AdminUserActivityType::AgreementVersionCreated
                : AdminUserActivityType::AgreementVersionUpdated,
            'agreement_version',
            $saved->getKey(),
            [
                'agreement_key' => $agreement->key,
                'agreement_version' => $saved->version,
                'locales' => $saved->translations->pluck('locale')->all(),
            ],
        );

        return $saved;
    }

    /** Publish a complete draft immediately and make it eligible for consent flows. */
    public function publish(AdminUser $actor, AgreementVersion $version): AgreementVersion
    {
        $this->assertPermission($actor, AdminPermissionKey::AgreementsPublish);
        $this->assertDraft($version);
        $version->loadMissing(['agreement', 'translations']);
        $this->assertBaseTranslationExists(
            $version->agreement,
            $version->translations->mapWithKeys(fn (AgreementVersionTranslation $translation): array => [
                $translation->locale => ['title' => $translation->title, 'body' => $translation->body],
            ])->all(),
        );

        $version->forceFill([
            'status' => AgreementStatus::Active,
            'published_at' => now(),
        ])->save();
        $version->agreement->touch();

        $this->activity->record(
            $actor,
            AdminUserActivityType::AgreementVersionPublished,
            'agreement_version',
            $version->getKey(),
            [
                'agreement_key' => $version->agreement->key,
                'agreement_version' => $version->version,
                'locales' => $version->translations->pluck('locale')->all(),
            ],
        );

        return $version->refresh();
    }

    /** @return array<string, mixed> */
    private function validate(array $data, ?AgreementVersion $version): array
    {
        $rules = [
            'agreement_id' => ['required', 'integer', Rule::exists('agreements', 'id')],
            'version' => [
                'required',
                'string',
                'max:64',
                Rule::unique('agreement_versions', 'version')
                    ->where('agreement_id', $data['agreement_id'] ?? 0)
                    ->ignore($version?->getKey()),
            ],
            'translations' => ['required', 'array'],
        ];

        foreach ($this->locales->codes() as $locale) {
            $rules["translations.{$locale}"] = ['nullable', 'array'];
            $rules["translations.{$locale}.title"] = ['nullable', 'string', 'max:255'];
            $rules["translations.{$locale}.body"] = ['nullable', 'string', $this->allowedHtml];
        }

        return $this->validator->make($data, $rules)->validate();
    }

    /** Require a complete base translation before a draft can be saved or published. */
    private function assertBaseTranslationExists(Agreement $agreement, array $translations): void
    {
        $translation = $translations[$agreement->base_locale] ?? null;

        if (
            ! is_array($translation)
            || blank($translation['title'] ?? null)
            || blank($translation['body'] ?? null)
        ) {
            throw ValidationException::withMessages([
                "translations.{$agreement->base_locale}.title" => 'The base-locale title and body are required.',
            ]);
        }
    }

    /** Keep publication as a one-way transition even when published text editing is separately authorized. */
    private function assertDraft(AgreementVersion $version): void
    {
        if ($version->status === AgreementStatus::Active) {
            throw ValidationException::withMessages([
                'version' => 'This agreement version is already published.',
            ]);
        }
    }

    /** Resolve the narrowest permission required for the version lifecycle being changed. */
    private function savePermission(?AgreementVersion $version): AdminPermissionKey
    {
        if ($version === null) {
            return AdminPermissionKey::AgreementsCreate;
        }

        return $version->status === AgreementStatus::Active
            ? AdminPermissionKey::AgreementsPublishedUpdate
            : AdminPermissionKey::AgreementsUpdate;
    }

    /** @param array<string, mixed> $translation */
    private function translationHasContent(array $translation): bool
    {
        return filled($translation['title'] ?? null) && filled($translation['body'] ?? null);
    }

    private function assertPermission(AdminUser $actor, AdminPermissionKey $permission): void
    {
        abort_unless($this->permissions->can($actor, $permission), 403);
    }
}
