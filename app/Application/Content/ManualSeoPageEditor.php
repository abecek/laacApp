<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Content\SeoPageSource;
use App\Models\AdminUser;
use App\Models\Content\SeoPage;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ManualSeoPageEditor
{
    public function __construct(
        private Factory $validator,
        private DatabaseManager $database,
        private PublicLocaleRegistry $locales,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
    ) {}

    /**
     * Register SEO metadata for an existing localized public path.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    public function create(AdminUser $actor, array $data): SeoPage
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::ContentSeoUpdate), 403);
        $data['key'] = is_string($data['key'] ?? null) ? strtolower(trim($data['key'])) : $data['key'] ?? null;
        $data['path'] = $this->normalizePath($data['path'] ?? null);
        $validated = $this->validate($data);

        /** @var SeoPage $saved */
        $saved = $this->database->connection('app')->transaction(function () use ($validated): SeoPage {
            $page = SeoPage::query()->create([
                'key' => $validated['key'],
                'source' => SeoPageSource::Manual,
                'route_name' => null,
                'path' => $validated['path'],
                'is_active' => $validated['is_active'],
                'is_indexable' => $validated['is_indexable'],
            ]);

            foreach ($validated['translations'] as $locale => $translationData) {
                $page->translations()->create([
                    'locale' => $locale,
                    'seo_title' => $this->nullableString($translationData['seo_title'] ?? null),
                    'meta_description' => $this->nullableString($translationData['meta_description'] ?? null),
                ]);
            }

            return $page->fresh('translations') ?? $page;
        });

        $this->activity->record(
            $actor,
            AdminUserActivityType::SeoPageCreated,
            'seo_page',
            $saved->getKey(),
            [
                'seo_page_key' => $saved->key,
                'seo_page_path' => $saved->path,
                'locales' => array_keys($validated['translations']),
            ],
        );

        return $saved;
    }

    /**
     * Delete an admin-created SEO registry entry without permitting code-owned records to be removed.
     *
     * @throws Throwable
     */
    public function delete(AdminUser $actor, SeoPage $page): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::ContentSeoUpdate), 403);

        if ($page->source !== SeoPageSource::Manual) {
            throw ValidationException::withMessages([
                'record' => 'System SEO pages cannot be deleted. Deactivate them instead.',
            ]);
        }

        $pageId = $page->getKey();
        $pageKey = $page->key;
        $pagePath = $page->path;

        $this->database->connection('app')->transaction(
            static fn (): bool => (bool) $page->delete(),
        );

        $this->activity->record(
            $actor,
            AdminUserActivityType::SeoPageDeleted,
            'seo_page',
            $pageId,
            ['seo_page_key' => $pageKey, 'seo_page_path' => $pagePath],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{key: string, path: string, is_active: bool, is_indexable: bool, translations: array<string, array<string, mixed>>}
     */
    private function validate(array $data): array
    {
        $rules = [
            'key' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/',
                Rule::unique(SeoPage::class, 'key'),
            ],
            'path' => [
                'required',
                'string',
                'max:255',
                'regex:/^\/[A-Za-z0-9._~-]+(?:\/[A-Za-z0-9._~-]+)*$/',
                Rule::unique(SeoPage::class, 'path'),
                Rule::notIn(['/downloads']),
            ],
            'is_active' => ['required', 'boolean'],
            'is_indexable' => ['required', 'boolean'],
            'translations' => ['required', 'array:'.implode(',', $this->locales->codes())],
        ];

        foreach ($this->locales->codes() as $locale) {
            $rules["translations.{$locale}.seo_title"] = ['nullable', 'string', 'max:255'];
            $rules["translations.{$locale}.meta_description"] = ['nullable', 'string', 'max:500'];
        }

        /** @var array{key: string, path: string, is_active: bool, is_indexable: bool, translations: array<string, array<string, mixed>>} $validated */
        $validated = $this->validator->make($data, $rules)->validate();

        return $validated;
    }

    private function normalizePath(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $path = trim($value);

        if ($path === '/') {
            return $path;
        }

        return rtrim($path, '/');
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
