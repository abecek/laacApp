<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Content\ContentType;
use App\Models\AdminUser;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentCategoryTranslation;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ContentCategoryEditor
{
    public function __construct(
        private Factory $validator,
        private DatabaseManager $database,
        private PublicLocaleRegistry $locales,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    public function save(AdminUser $actor, ?ContentCategory $category, array $data): ContentCategory
    {
        $this->assertPermission(
            $actor,
            $category instanceof ContentCategory ?
                AdminPermissionKey::ContentUpdate : AdminPermissionKey::ContentCreate,
        );
        $validated = $this->validate($data);
        $type = ContentType::from($validated['type']);
        $this->assertTypeStaysStable($category, $type);
        $this->assertCompleteTranslations($validated['translations']);
        $this->assertEnglishTranslation($validated['translations']);
        $this->assertUniqueSlugs($validated['translations'], $category);

        /** @var ContentCategory $saved */
        $saved = $this->database->connection('app')->transaction(function () use (
            $category,
            $type,
            $validated,
        ): ContentCategory {
            $category ??= new ContentCategory;
            $category->forceFill([
                'type' => $type,
                'is_active' => $validated['is_active'],
                'sort_order' => $validated['sort_order'],
            ])->save();
            $keptLocales = [];

            foreach ($validated['translations'] as $locale => $translationData) {
                if (! $this->hasIdentity($translationData)) {
                    continue;
                }

                $keptLocales[] = $locale;
                $translation = $category->translations()->firstOrNew(['locale' => $locale]);
                $translation->fill([
                    'title' => trim($translationData['title']),
                    'slug' => trim($translationData['slug']),
                    'description' => $this->nullableString($translationData['description'] ?? null),
                ])->save();
            }

            $category->translations()->whereNotIn('locale', $keptLocales)->delete();
            $category->touch();

            return $category->fresh('translations') ?? $category;
        });

        $this->activity->record(
            $actor,
            $category instanceof ContentCategory
                ? AdminUserActivityType::ContentCategoryUpdated
                : AdminUserActivityType::ContentCategoryCreated,
            'content_category',
            $saved->getKey(),
            [
                'content_type' => $saved->type->value,
                'locales' => array_keys($validated['translations']),
                'changed_fields' => ['type', 'is_active', 'sort_order', 'translations'],
            ],
        );

        return $saved;
    }

    public function delete(AdminUser $actor, ContentCategory $category): void
    {
        $this->assertPermission($actor, AdminPermissionKey::ContentDelete);
        $category->delete();
        $this->activity->record(
            $actor,
            AdminUserActivityType::ContentCategoryDeleted,
            'content_category',
            $category->getKey(),
            ['content_type' => $category->type->value],
        );
    }

    public function restore(AdminUser $actor, ContentCategory $category): void
    {
        $this->assertPermission($actor, AdminPermissionKey::ContentDelete);
        $category->restore();
        $this->activity->record(
            $actor,
            AdminUserActivityType::ContentCategoryRestored,
            'content_category',
            $category->getKey(),
            ['content_type' => $category->type->value],
        );
    }

    private function assertPermission(AdminUser $actor, AdminPermissionKey $permission): void
    {
        abort_unless($this->permissions->can($actor, $permission), 403);
    }

    private function assertTypeStaysStable(?ContentCategory $category, ContentType $type): void
    {
        if ($category instanceof ContentCategory && $category->type !== $type) {
            throw ValidationException::withMessages([
                'type' => 'The category type cannot be changed after creation.',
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
                throw ValidationException::withMessages([
                    "translations.{$locale}.title" => 'A translation requires both a title and slug.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, is_active: bool, sort_order: int, translations: array<string, array<string, mixed>>}
     */
    private function validate(array $data): array
    {
        $rules = [
            'type' => ['required', Rule::in([ContentType::News->value, ContentType::Changelog->value])],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'translations' => ['required', 'array'],
        ];

        foreach ($this->locales->codes() as $locale) {
            $prefix = "translations.{$locale}";
            $rules["{$prefix}.title"] = ['nullable', 'string', 'max:255'];
            $rules["{$prefix}.slug"] = ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'];
            $rules["{$prefix}.description"] = ['nullable', 'string', 'max:5000'];
        }

        /** @var array{type: string, is_active: bool, sort_order: int, translations: array<string, array<string, mixed>>} $validated */
        $validated = $this->validator->make($data, $rules)->validate();

        return $validated;
    }

    /** @param array<string, array<string, mixed>> $translations */
    private function assertEnglishTranslation(array $translations): void
    {
        if (! $this->hasIdentity($translations['en'] ?? [])) {
            throw ValidationException::withMessages([
                'translations.en.title' => 'Categories require an English fallback title and slug.',
            ]);
        }
    }

    /** @param array<string, array<string, mixed>> $translations */
    private function assertUniqueSlugs(array $translations, ?ContentCategory $category): void
    {
        foreach ($translations as $locale => $translationData) {
            if (! $this->hasIdentity($translationData)) {
                continue;
            }

            $query = ContentCategoryTranslation::query()
                ->where('locale', $locale)
                ->where('slug', trim($translationData['slug']));

            if ($category instanceof ContentCategory) {
                $query->where('content_category_id', '!=', $category->getKey());
            }

            if ($query->exists()) {
                throw ValidationException::withMessages([
                    "translations.{$locale}.slug" => 'This localized category slug is already in use.',
                ]);
            }
        }
    }

    /** @param array<string, mixed> $translation */
    private function hasIdentity(array $translation): bool
    {
        return is_string($translation['title'] ?? null)
            && trim($translation['title']) !== ''
            && is_string($translation['slug'] ?? null)
            && trim($translation['slug']) !== '';
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
