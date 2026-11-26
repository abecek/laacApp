<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Downloads\DownloadsPage;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Content\ContentBodyFormat;
use App\Domain\Content\ContentEditorScope;
use App\Domain\Content\ContentPublicationPolicy;
use App\Domain\Content\ContentStatus;
use App\Domain\Content\ContentType;
use App\Models\AdminUser;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.ExcessiveClassComplexity")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ContentEntryEditor
{
    public function __construct(
        private Factory $validator,
        private DatabaseManager $database,
        private PublicLocaleRegistry $locales,
        private ContentPublicationPolicy $publicationPolicy,
        private ContentHtmlSanitizer $htmlSanitizer,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
    ) {}

    /**
     * Persist one language-independent entry and its complete set of real translations.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    public function save(AdminUser $actor, ?ContentEntry $entry, array $data): ContentEntry
    {
        return $this->saveInScope($actor, $entry, $data, ContentEditorScope::Posts);
    }

    /**
     * Persist one CMS Page through the shared content aggregate.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    public function savePage(AdminUser $actor, ?ContentEntry $entry, array $data): ContentEntry
    {
        return $this->saveInScope($actor, $entry, $data, ContentEditorScope::Pages);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    private function saveInScope(
        AdminUser $actor,
        ?ContentEntry $entry,
        array $data,
        ContentEditorScope $scope,
    ): ContentEntry {
        $this->authorizeSave($actor, $entry, $scope);
        $isDownloadsPage = $entry?->system_key === DownloadsPage::KEY;
        $validated = $this->validate($data, $scope, $isDownloadsPage);
        $type = ContentType::from($validated['type']);
        $routeScope = $this->getRouteScope($type, $isDownloadsPage);
        $status = ContentStatus::from($validated['status']);
        $publishedAt = $this->publishedAt($validated['published_at'] ?? null);

        if ($status === ContentStatus::Published && $publishedAt === null) {
            $publishedAt = CarbonImmutable::now();
        }

        $this->authorizePublicationChange($actor, $entry, $status, $publishedAt, $scope);
        $this->assertTypeStaysStable($entry, $type);
        $this->assertPublicationState($status, $publishedAt);
        $this->assertCategoryMatches($validated['category_id'] ?? null, $type);
        $this->assertBaseTranslation($validated['base_locale'], $validated['translations']);
        $this->assertCompleteTranslations($validated['translations']);
        $this->assertUniqueSlugs($validated['translations'], $routeScope, $entry);
        if ($scope !== ContentEditorScope::Pages) {
            $this->assertPublishedSlugsStayStable($entry, $validated['translations']);
        }

        /** @var ContentEntry $saved */
        $saved = $this->database->connection('app')->transaction(function () use (
            $entry,
            $type,
            $routeScope,
            $status,
            $publishedAt,
            $validated,
        ): ContentEntry {
            $entry ??= new ContentEntry;
            $entry->forceFill([
                'type' => $type,
                'status' => $status,
                'base_locale' => $validated['base_locale'],
                'category_id' => $validated['category_id'] ?? null,
                'published_at' => $publishedAt,
            ])->save();
            if ($entry->system_key === 'downloads' && array_key_exists('download_library_enabled', $validated)) {
                $entry->forceFill(['download_library_enabled' => $validated['download_library_enabled']])->save();
            }

            $keptLocales = [];

            foreach ($validated['translations'] as $locale => $translationData) {
                if (! $this->translationHasIdentity($translationData)) {
                    continue;
                }

                $keptLocales[] = $locale;
                $translation = $entry->translations()->firstOrNew(['locale' => $locale]);
                $translation->fill([
                    'route_scope' => $routeScope,
                    'title' => trim($translationData['title']),
                    'slug' => trim($translationData['slug']),
                    'excerpt' => $this->nullableString($translationData['excerpt'] ?? null),
                    'body' => $this->htmlSanitizer->sanitize($this->nullableString($translationData['body'] ?? null)),
                    'body_format' => ContentBodyFormat::Html,
                    'seo_title' => $this->nullableString($translationData['seo_title'] ?? null),
                    'meta_description' => $this->nullableString($translationData['meta_description'] ?? null),
                    'is_indexable' => (bool) ($translationData['is_indexable'] ?? false),
                ]);
                $translation->save();
            }

            $entry->translations()->whereNotIn('locale', $keptLocales)->delete();
            $entry->touch();

            return $entry->fresh(['translations', 'category.translations']) ?? $entry;
        });

        $this->recordSave($actor, $entry, $saved, $validated);

        return $saved;
    }

    public function delete(AdminUser $actor, ContentEntry $entry): void
    {
        abort_if($entry->system_key !== null, 403);
        $this->assertPermission($actor, $entry->type === ContentType::Page
            ? AdminPermissionKey::ContentPagesDelete
            : AdminPermissionKey::ContentDelete);
        $entry->delete();
        $this->activity->record(
            $actor,
            AdminUserActivityType::ContentEntryDeleted,
            'content_entry',
            $entry->getKey(),
            ['content_type' => $entry->type->value],
        );
    }

    public function restore(AdminUser $actor, ContentEntry $entry): void
    {
        $this->assertPermission($actor, $entry->type === ContentType::Page
            ? AdminPermissionKey::ContentPagesDelete
            : AdminPermissionKey::ContentDelete);
        $entry->restore();
        $this->activity->record(
            $actor,
            AdminUserActivityType::ContentEntryRestored,
            'content_entry',
            $entry->getKey(),
            ['content_type' => $entry->type->value],
        );
    }

    private function authorizeSave(
        AdminUser $actor,
        ?ContentEntry $entry,
        ContentEditorScope $scope,
    ): void {
        $permission = match ($scope) {
            ContentEditorScope::Pages => $entry instanceof ContentEntry
                ? AdminPermissionKey::ContentPagesUpdate
                : AdminPermissionKey::ContentPagesCreate,
            ContentEditorScope::Posts => $entry instanceof ContentEntry
                ? AdminPermissionKey::ContentUpdate
                : AdminPermissionKey::ContentCreate,
        };
        $this->assertPermission($actor, $permission);
    }

    private function authorizePublicationChange(
        AdminUser $actor,
        ?ContentEntry $entry,
        ContentStatus $status,
        ?CarbonImmutable $publishedAt,
        ContentEditorScope $scope,
    ): void {
        $permission = $scope === ContentEditorScope::Pages
            ? AdminPermissionKey::ContentPagesPublish
            : AdminPermissionKey::ContentPublish;

        if (! $entry instanceof ContentEntry) {
            if ($status !== ContentStatus::Draft || $publishedAt !== null) {
                $this->assertPermission($actor, $permission);
            }

            return;
        }

        if ($entry->status !== $status || ! $this->publicationDatesMatch($entry->published_at, $publishedAt)) {
            $this->assertPermission($actor, $permission);
        }
    }

    private function publicationDatesMatch(?CarbonImmutable $current, ?CarbonImmutable $requested): bool
    {
        if ($current === null || $requested === null) {
            return $current === $requested;
        }

        return $current->equalTo($requested);
    }

    private function assertPermission(AdminUser $actor, AdminPermissionKey $permission): void
    {
        abort_unless($this->permissions->can($actor, $permission), 403);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     type: string, status: string, base_locale: string, category_id?: int|null, published_at?: mixed,
     *     download_library_enabled?: bool, translations: array<string, array<string, mixed>>
     * }
     */
    private function validate(array $data, ContentEditorScope $scope, bool $isDownloadsPage): array
    {
        $rules = [
            'type' => $scope === ContentEditorScope::Pages
                ? ['required', Rule::in([ContentType::Page->value])]
                : ['required', Rule::enum(ContentType::class), Rule::notIn([ContentType::Page->value])],
            'status' => ['required', Rule::enum(ContentStatus::class)],
            'base_locale' => ['required', Rule::in($this->locales->codes())],
            'category_id' => ['nullable', 'integer'],
            'published_at' => ['nullable', 'date'],
            'translations' => ['required', 'array'],
            'download_library_enabled' => ['sometimes', 'boolean'],
        ];

        foreach ($this->locales->codes() as $locale) {
            $prefix = "translations.{$locale}";
            $rules["{$prefix}.title"] = ['nullable', 'string', 'max:255'];
            $rules["{$prefix}.slug"] = ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'];
            $rules["{$prefix}.excerpt"] = ['nullable', 'string', 'max:5000'];
            $rules["{$prefix}.body"] = ['nullable', 'string', 'max:500000'];
            $rules["{$prefix}.seo_title"] = ['nullable', 'string', 'max:255'];
            $rules["{$prefix}.meta_description"] = ['nullable', 'string', 'max:500'];
            $rules["{$prefix}.is_indexable"] = ['boolean'];
        }

        /** @var array{
         *     type: string, status: string, base_locale: string, category_id?: int|null, published_at?: mixed,
         *     download_library_enabled?: bool, translations: array<string, array<string, mixed>>
         * } $validated */
        $validated = $this->validator->make($data, $rules)->validate();

        if ($scope === ContentEditorScope::Pages) {
            $validated['translations'] = $this->resolvePageSlugs(
                $validated['translations'],
                $validated['base_locale'],
                $isDownloadsPage,
            );
        }

        return $validated;
    }

    /**
     * Use the base slug for a titled CMS translation whose editor left the slug blank.
     *
     * @param  array<string, array<string, mixed>>  $translations
     * @return array<string, array<string, mixed>>
     */
    private function resolvePageSlugs(array $translations, string $baseLocale, bool $isDownloadsPage): array
    {
        $baseSlug = $this->nullableString($translations[$baseLocale]['slug'] ?? null);
        foreach ($translations as $locale => $translation) {
            $hasTitle = $this->nullableString($translation['title'] ?? null) !== null;
            if ($isDownloadsPage) {
                $translations[$locale]['slug'] = $hasTitle ? DownloadsPage::KEY : null;
            } elseif ($locale !== $baseLocale && $hasTitle && $this->nullableString($translation['slug'] ?? null) === null) {
                $translations[$locale]['slug'] = $baseSlug;
            }
        }

        return $translations;
    }

    /** Keep the fixed Downloads route separate from ordinary CMS page routes. */
    private function getRouteScope(ContentType $type, bool $isDownloadsPage): string
    {
        return $isDownloadsPage ? DownloadsPage::KEY : $type->value;
    }

    private function publishedAt(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse((string) $value);
    }

    private function assertPublicationState(ContentStatus $status, ?CarbonImmutable $publishedAt): void
    {
        try {
            $this->publicationPolicy->assertValid($status, $publishedAt);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'published_at' => $exception->getMessage(),
            ]);
        }
    }

    private function assertCategoryMatches(mixed $categoryId, ContentType $type): void
    {
        if ($categoryId === null || $categoryId === '') {
            return;
        }

        $category = ContentCategory::query()->find($categoryId);

        if (! $category instanceof ContentCategory || $category->type !== $type) {
            throw ValidationException::withMessages([
                'category_id' => 'The selected category must belong to the content type.',
            ]);
        }
    }

    private function assertTypeStaysStable(?ContentEntry $entry, ContentType $type): void
    {
        if ($entry instanceof ContentEntry && $entry->type !== $type) {
            throw ValidationException::withMessages([
                'type' => 'The content type cannot be changed after creation.',
            ]);
        }
    }

    /** @param array<string, array<string, mixed>> $translations */
    private function assertCompleteTranslations(array $translations): void
    {
        foreach ($translations as $locale => $translation) {
            $hasTitle = $this->nullableString($translation['title'] ?? null) !== null;
            $hasSlug = $this->nullableString($translation['slug'] ?? null) !== null;

            if ($hasTitle !== $hasSlug) {
                $field = $hasTitle ? 'slug' : 'title';
                throw ValidationException::withMessages([
                    "translations.{$locale}.{$field}" => 'A translation requires both a title and slug.',
                ]);
            }
        }
    }

    /** @param array<string, array<string, mixed>> $translations */
    private function assertBaseTranslation(string $baseLocale, array $translations): void
    {
        $translation = $translations[$baseLocale] ?? [];

        if (! $this->translationHasIdentity($translation)) {
            $field = $this->nullableString($translation['title'] ?? null) === null ? 'title' : 'slug';
            throw ValidationException::withMessages([
                "translations.{$baseLocale}.{$field}" => 'The base locale requires a title and slug.',
            ]);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $translations
     */
    private function assertUniqueSlugs(array $translations, string $routeScope, ?ContentEntry $entry): void
    {
        foreach ($translations as $locale => $translationData) {
            if (! $this->translationHasIdentity($translationData)) {
                continue;
            }

            $query = ContentEntryTranslation::query()
                ->where('locale', $locale)
                ->where('route_scope', $routeScope)
                ->where('slug', trim($translationData['slug']));

            if ($entry instanceof ContentEntry) {
                $query->where('content_entry_id', '!=', $entry->getKey());
            }

            if ($query->exists()) {
                throw ValidationException::withMessages([
                    "translations.{$locale}.slug" => 'This localized slug is already in use.',
                ]);
            }
        }
    }

    /** @param array<string, array<string, mixed>> $translations */
    private function assertPublishedSlugsStayStable(?ContentEntry $entry, array $translations): void
    {
        if (! $entry instanceof ContentEntry
            || ! $entry->effectivelyPublished()->whereKey($entry->getKey())->exists()) {
            return;
        }

        foreach ($entry->translations as $existing) {
            $newSlug = $translations[$existing->locale]['slug'] ?? null;

            if (is_string($newSlug) && trim($newSlug) !== $existing->slug) {
                throw ValidationException::withMessages([
                    "translations.{$existing->locale}.slug" => 'Published slugs stay locked until redirect history exists.',
                ]);
            }
        }
    }

    /** @param array<string, mixed> $translation */
    private function translationHasIdentity(array $translation): bool
    {
        return is_string($translation['title'] ?? null)
            && trim($translation['title']) !== ''
            && is_string($translation['slug'] ?? null)
            && trim($translation['slug']) !== '';
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function recordSave(
        AdminUser $actor,
        ?ContentEntry $previous,
        ContentEntry $saved,
        array $validated,
    ): void {
        $created = ! $previous instanceof ContentEntry;
        $oldStatus = $previous?->getRawOriginal('status');
        $newStatus = $saved->getRawOriginal('status');
        $context = [
            'changed_fields' => $this->changedFields($previous, $validated),
            'content_type' => $saved->type->value,
            'base_locale' => $saved->base_locale,
            'locales' => array_keys($validated['translations']),
        ];

        $this->activity->record(
            $actor,
            $created ? AdminUserActivityType::ContentEntryCreated : AdminUserActivityType::ContentEntryUpdated,
            'content_entry',
            $saved->getKey(),
            $context,
        );

        if (! $created && $oldStatus !== $newStatus) {
            $this->activity->record(
                $actor,
                AdminUserActivityType::ContentEntryStatusChanged,
                'content_entry',
                $saved->getKey(),
                ['from_status' => $oldStatus, 'to_status' => $newStatus],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<string>
     */
    private function changedFields(?ContentEntry $previous, array $validated): array
    {
        if (! $previous instanceof ContentEntry) {
            return ['type', 'status', 'base_locale', 'category_id', 'published_at', 'translations'];
        }

        $fields = [];

        foreach (['type', 'status', 'base_locale', 'category_id', 'published_at'] as $field) {
            if ((string) $previous->getRawOriginal($field) !== (string) ($validated[$field] ?? '')) {
                $fields[] = $field;
            }
        }

        $fields[] = 'translations';

        return $fields;
    }
}
