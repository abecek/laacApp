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
use App\Models\Content\NavigationMenu;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\Facades\DB;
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

        return DB::connection('app')->transaction(function () use ($actor, $item, $data): NavigationItem {
            NavigationMenu::lockForEditing();
            $item = $item === null ? null : NavigationItem::query()->findOrFail($item->id);
            $validated = $this->validate($data, $item);
            $validated['navigation_section_id'] ??= null;
            $validated['parent_id'] ??= null;
            $this->assertLabelExists($validated['translations']);
            $type = NavigationLinkType::from($validated['link_type']);
            $this->assertTarget($type, $validated);
            $this->assertSection($validated);
            $this->assertParent($validated, $item);
            $before = $item?->only([
                'navigation_menu_id', 'navigation_section_id', 'parent_id', 'sort_order', 'is_active',
            ]);
            $item = $this->persistItem($item, $validated, $type);
            if ($item->wasChanged(['navigation_menu_id', 'navigation_section_id'])) {
                NavigationItem::query()->where('parent_id', $item->id)->update($item->only([
                    'navigation_menu_id', 'navigation_section_id',
                ]));
            }
            $locales = $this->syncTranslations($item, $validated['translations']);
            $item->touch();
            $this->recordSave($actor, $item, $validated, $type, $locales, $before);
            DB::connection('app')->afterCommit($this->cache->clear(...));

            return $item->load(['translations', 'menu', 'section', 'page.translations']);
        });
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
            'navigation_section_id' => ['nullable', 'integer', 'exists:app.navigation_sections,id'],
            'parent_id' => ['nullable', 'integer', 'exists:app.navigation_items,id'],
            'link_type' => ['required', Rule::enum(NavigationLinkType::class)],
            'content_entry_id' => ['nullable', 'integer'],
            'route_name' => ['nullable', 'string', Rule::in(config('navigation.system_routes', []))],
            'external_url' => ['nullable', 'url:http,https', 'max:2048'],
            'audience' => ['required', Rule::enum(NavigationAudience::class)],
            'open_in_new_tab' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['required', 'integer', 'between:0,2147483647'],
            'translations' => ['required', 'array:'.implode(',', $this->locales->codes())],
        ];
        foreach ($this->locales->codes() as $locale) {
            $rules["translations.$locale"] = ['nullable', 'array:label'];
            $rules["translations.$locale.label"] = ['nullable', 'string', 'max:255'];
        }

        return $this->validator->make($data, $rules)->validate();
    }

    /** @param array<string, array<string, mixed>> $translations */
    private function assertLabelExists(array $translations): void
    {
        if (! collect($translations)->contains(
            fn (?array $translation): bool => filled($translation['label'] ?? null),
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

        $item->translations()->whereIn('locale', $this->locales->codes())->whereNotIn('locale', $locales)->delete();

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
        ?array $before,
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
                'previous_placement' => $before,
                'placement' => $item->only([
                    'navigation_menu_id', 'navigation_section_id', 'parent_id', 'sort_order', 'is_active',
                ]),
            ],
        );
    }

    public function delete(AdminUser $actor, NavigationItem $item): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::NavigationUpdate), 403);
        DB::connection('app')->transaction(function () use ($actor, $item): void {
            NavigationMenu::lockForEditing();
            if (NavigationItem::query()->where('parent_id', $item->id)->exists()) {
                throw ValidationException::withMessages(['item' => 'Move or remove its child links first.']);
            }
            NavigationItem::query()->findOrFail($item->id)->delete();
            $this->activity->record($actor, AdminUserActivityType::NavigationItemDeleted, 'navigation_item', $item->id);
            DB::connection('app')->afterCommit($this->cache->clear(...));
        });
    }

    /** Reorder exactly one set of sibling links in the selected placement. */
    public function reorder(AdminUser $actor, string $scope, array $order): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::NavigationUpdate), 403);
        $this->validator->make(['order' => $order], [
            'order' => ['required', 'array', 'list'], 'order.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])->validate();
        if (preg_match('/^(\d+):(\d+):(\d+)$/D', $scope, $matches) !== 1) {
            throw ValidationException::withMessages(['order' => 'Select a placement before reordering.']);
        }
        [$menuId, $sectionId, $parentId] = array_map(intval(...), array_slice($matches, 1));
        $ids = array_map(intval(...), $order);
        DB::connection('app')->transaction(function () use ($actor, $ids, $menuId, $sectionId, $parentId): void {
            NavigationMenu::lockForEditing();
            $siblings = NavigationItem::query()
                ->where('navigation_menu_id', $menuId)
                ->where('navigation_section_id', $sectionId ?: null)
                ->where('parent_id', $parentId ?: null)
                ->pluck('id')->all();
            if (count($siblings) !== count($ids) || array_diff($siblings, $ids) !== []) {
                throw ValidationException::withMessages(['order' => 'Reorder all links in one placement.']);
            }
            foreach ($ids as $index => $id) {
                NavigationItem::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
            $this->activity->record(
                $actor,
                AdminUserActivityType::NavigationItemsReordered,
                'navigation_menu',
                $menuId,
                ['section_id' => $sectionId ?: null, 'parent_id' => $parentId ?: null, 'link_ids' => $ids],
            );
            DB::connection('app')->afterCommit($this->cache->clear(...));
        });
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
    private function assertSection(array $data): void
    {
        $menu = NavigationMenu::query()->findOrFail($data['navigation_menu_id']);
        $sectionId = $data['navigation_section_id'];
        if ($menu->supportsSections()) {
            if ($sectionId === null || ! $menu->sections()->whereKey($sectionId)->exists()) {
                throw ValidationException::withMessages([
                    'navigation_section_id' => 'Choose a section in this region.',
                ]);
            }
        } elseif ($sectionId !== null) {
            throw ValidationException::withMessages(['navigation_section_id' => 'This region has no sections.']);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertParent(array $data, ?NavigationItem $item): void
    {
        $parentId = $data['parent_id'] ?? null;
        if ($parentId === null) {
            return;
        }

        if ($item !== null && ((int) $parentId === $item->id
            || NavigationItem::query()->where('parent_id', $item->id)->exists())) {
            throw ValidationException::withMessages([
                'parent_id' => 'An item with child links must stay at the top level.',
            ]);
        }

        $validParent = NavigationItem::query()
            ->whereKey($parentId)
            ->where('navigation_menu_id', $data['navigation_menu_id'])
            ->where('navigation_section_id', $data['navigation_section_id'])
            ->whereNull('parent_id')
            ->exists();

        if (! $validParent) {
            throw ValidationException::withMessages([
                'parent_id' => 'The parent must be a top-level item in the same placement.',
            ]);
        }
    }
}
