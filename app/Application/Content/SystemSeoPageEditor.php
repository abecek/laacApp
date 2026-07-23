<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Content\SeoPage;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\DatabaseManager;
use Throwable;

final readonly class SystemSeoPageEditor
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
    public function update(AdminUser $actor, SeoPage $page, array $data): SeoPage
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::ContentSeoUpdate), 403);
        $validated = $this->validate($data);

        /** @var SeoPage $saved */
        $saved = $this->database->connection('app')->transaction(function () use ($page, $validated): SeoPage {
            $page->forceFill([
                'is_active' => $validated['is_active'],
                'is_indexable' => $validated['is_indexable'],
            ])->save();

            foreach ($validated['translations'] as $locale => $translationData) {
                $translation = $page->translations()->firstOrNew(['locale' => $locale]);
                $translation->fill([
                    'seo_title' => $this->nullableString($translationData['seo_title'] ?? null),
                    'meta_description' => $this->nullableString($translationData['meta_description'] ?? null),
                ])->save();
            }

            $page->touch();

            return $page->fresh('translations') ?? $page;
        });

        $this->activity->record(
            $actor,
            AdminUserActivityType::SeoPageUpdated,
            'seo_page',
            $saved->getKey(),
            [
                'seo_page_key' => $saved->key,
                'locales' => array_keys($validated['translations']),
                'changed_fields' => ['is_active', 'is_indexable', 'translations'],
            ],
        );

        return $saved;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{is_active: bool, is_indexable: bool, translations: array<string, array<string, mixed>>}
     */
    private function validate(array $data): array
    {
        $rules = [
            'is_active' => ['required', 'boolean'],
            'is_indexable' => ['required', 'boolean'],
            'translations' => ['required', 'array:'.implode(',', $this->locales->codes())],
        ];

        foreach ($this->locales->codes() as $locale) {
            $rules["translations.{$locale}.seo_title"] = ['nullable', 'string', 'max:255'];
            $rules["translations.{$locale}.meta_description"] = ['nullable', 'string', 'max:500'];
        }

        /** @var array{is_active: bool, is_indexable: bool, translations: array<string, array<string, mixed>>} $validated */
        $validated = $this->validator->make($data, $rules)->validate();

        return $validated;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
