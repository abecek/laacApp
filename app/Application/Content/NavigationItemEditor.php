<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Content\ContentType;
use App\Domain\Content\NavigationAudience;
use App\Domain\Content\NavigationLinkType;
use App\Models\AdminUser;
use App\Models\Content\ContentEntry;
use App\Models\Content\NavigationItem;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class NavigationItemEditor
{
    public function __construct(
        private Factory $validator,
        private PublicLocaleRegistry $locales,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
        private NavigationCache $cache,
    ) {}

    /** @param array<string,mixed> $data */
    public function save(AdminUser $actor, ?NavigationItem $item, array $data): NavigationItem
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::NavigationUpdate), 403);
        $validated = $this->validate($data, $item);
        $this->assertLabelExists($validated['translations']);
        $type = NavigationLinkType::from($validated['link_type']);
        $this->assertTarget($type, $validated);
        $this->assertParent($validated, $item);
        $item = $this->persistItem($item, $validated, $type);
        $locales = $this->syncTranslations($item, $validated['translations']);
        $item->touch();
        $this->recordSave($actor, $item, $validated, $type, $locales);
        $this->cache->clear();

        return $item->fresh(['translations', 'menu', 'page.translations']) ?? $item;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, ?NavigationItem $item): array
    {
        $rules = [
            'key' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/',
                Rule::unique('app.navigation_items', 'key')->ignore($item?->getKey()),
            ],
            'navigation_menu_id' => ['required', 'integer', 'exists:app.navigation_menus,id'],
            'parent_id' => ['nullable', 'integer', 'exists:app.navigation_items,id'],
            'link_type' => ['required', Rule::enum(NavigationLinkType::class)],
            'content_entry_id' => ['nullable', 'integer'],
            'route_name' => ['nullable', 'string', Rule::in(config('navigation.system_routes', []))],
            'external_url' => ['nullable', 'url:http,https', 'max:2048'],
            'audience' => ['required', Rule::enum(NavigationAudience::class)],
            'open_in_new_tab' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'translations' => ['required', 'array'],
        ];
        foreach ($this->locales->codes() as $locale) {
            $rules["translations.$locale.label"] = ['nullable', 'string', 'max:255'];
        }

        return $this->validator->make($data, $rules)->validate();
    }

    /** @param array<string, array<string, mixed>> $translations */
    private function assertLabelExists(array $translations): void
    {
        if (! collect($translations)->contains(
            fn (array $translation): bool => filled($translation['label'] ?? null),
        )) {
            throw ValidationException::withMessages([
                'translations' => 'At least one localized label is required.',
            ]);
        }
    }

    /** @param array<string, mixed> $validated */
    private function persistItem(
        ?NavigationItem $item,
        array $validated,
        NavigationLinkType $type,
    ): NavigationItem {
        $item ??= new NavigationItem;
        $item->fill([
            ...$validated,
            'content_entry_id' => $type === NavigationLinkType::CmsPage
                ? $validated['content_entry_id']
                : null,
            'route_name' => $type === NavigationLinkType::SystemRoute ? $validated['route_name'] : null,
            'external_url' => $type === NavigationLinkType::ExternalUrl ? $validated['external_url'] : null,
        ])->save();

        return $item;
    }

    /**
     * @param  array<string, array<string, mixed>>  $translations
     * @return list<string>
     */
    private function syncTranslations(NavigationItem $item, array $translations): array
    {
        $locales = [];
        foreach ($translations as $locale => $translation) {
            $label = trim((string) ($translation['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $locales[] = $locale;
            $item->translations()->updateOrCreate(['locale' => $locale], ['label' => $label]);
        }

        $item->translations()->whereNotIn('locale', $locales)->delete();

        return $locales;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $locales
     */
    private function recordSave(
        AdminUser $actor,
        NavigationItem $item,
        array $validated,
        NavigationLinkType $type,
        array $locales,
    ): void {
        $this->activity->record(
            $actor,
            $item->wasRecentlyCreated
                ? AdminUserActivityType::NavigationItemCreated
                : AdminUserActivityType::NavigationItemUpdated,
            'navigation_item',
            $item->getKey(),
            [
                'link_type' => $type->value,
                'audience' => $validated['audience'],
                'locales' => $locales,
            ],
        );
    }

    public function delete(AdminUser $actor, NavigationItem $item): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::NavigationUpdate), 403);
        $id = $item->getKey();
        $item->delete();
        $this->cache->clear();
        $this->activity->record($actor, AdminUserActivityType::NavigationItemDeleted, 'navigation_item', $id);
    }

    /** Record and invalidate the ordering written by Filament's bulk reorder operation. */
    public function recordReorder(AdminUser $actor): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::NavigationUpdate), 403);
        $this->cache->clear();
        $this->activity->record(
            $actor,
            AdminUserActivityType::NavigationItemsReordered,
            'navigation_menu',
            context: ['changed_fields' => ['sort_order']],
        );
    }

    /** @param array<string,mixed> $data */
    private function assertTarget(NavigationLinkType $type, array $data): void
    {
        if ($type === NavigationLinkType::SystemRoute && blank($data['route_name'] ?? null)) {
            throw ValidationException::withMessages(['route_name' => 'Select a system route.']);
        }
        if ($type === NavigationLinkType::ExternalUrl && blank($data['external_url'] ?? null)) {
            throw ValidationException::withMessages(['external_url' => 'Enter an HTTP or HTTPS URL.']);
        }
        if ($type === NavigationLinkType::CmsPage) {
            $page = ContentEntry::query()
                ->whereKey($data['content_entry_id'] ?? null)
                ->where('type', ContentType::Page->value)
                ->first();
            if (! $page) {
                throw ValidationException::withMessages(['content_entry_id' => 'Select a CMS Page.']);
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function assertParent(array $data, ?NavigationItem $item): void
    {
        $parentId = $data['parent_id'] ?? null;
        if ($parentId === null) {
            return;
        }

        if ($item instanceof NavigationItem && $parentId === $item->getKey()) {
            throw ValidationException::withMessages(['parent_id' => 'An item cannot be its own parent.']);
        }

        $validParent = NavigationItem::query()
            ->whereKey($parentId)
            ->where('navigation_menu_id', $data['navigation_menu_id'])
            ->whereNull('parent_id')
            ->exists();

        if (! $validParent) {
            throw ValidationException::withMessages([
                'parent_id' => 'The parent must be a top-level item in the same menu.',
            ]);
        }
    }
}
