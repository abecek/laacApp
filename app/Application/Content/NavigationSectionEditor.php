<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Content\NavigationMenu;
use App\Models\Content\NavigationSection;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class NavigationSectionEditor
{
    public function __construct(
        private Factory $validator,
        private PublicLocaleRegistry $locales,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
        private NavigationCache $cache,
    ) {}

    /** Persist a translated left-sidebar section or right-sidebar panel. */
    public function save(AdminUser $actor, ?NavigationSection $section, array $data): NavigationSection
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::NavigationUpdate), 403);
        $locales = $this->locales->codes();
        $validated = $this->validator->make($data, [
            'navigation_menu_id' => ['required', 'integer', 'exists:app.navigation_menus,id'],
            'labels' => ['required', 'array:'.implode(',', $locales)],
            'labels.*' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'between:0,2147483647'],
            'is_active' => ['required', 'boolean'],
        ])->validate();
        $labels = array_filter(array_map(
            static fn (?string $value): string => trim($value ?? ''), $validated['labels'],
        ), static fn (string $label): bool => $label !== '');
        if ($labels === []) {
            throw ValidationException::withMessages(['labels.'.$this->locales->default() => 'Enter a section name.']);
        }

        return DB::connection('app')->transaction(function () use ($actor, $section, $validated, $labels, $locales) {
            NavigationMenu::lockForEditing();
            $menu = NavigationMenu::query()->findOrFail($validated['navigation_menu_id']);
            if (! $menu->supportsSections()) {
                throw ValidationException::withMessages(['navigation_menu_id' => 'Choose a sidebar.']);
            }
            $section = $section === null ? new NavigationSection : NavigationSection::query()->findOrFail($section->id);
            if ($section->exists && $section->navigation_menu_id !== $menu->id) {
                throw ValidationException::withMessages([
                    'navigation_menu_id' => 'A section stays in its original region.',
                ]);
            }
            $previousLabels = array_diff_key($section->labels ?? [], array_fill_keys($locales, true));
            $section->fill([...$validated, 'labels' => [...$previousLabels, ...$labels]])->save();
            $this->activity->record($actor, $section->wasRecentlyCreated
                ? AdminUserActivityType::NavigationSectionCreated : AdminUserActivityType::NavigationSectionUpdated,
                'navigation_section', $section->id, [
                    'menu_key' => $menu->key,
                    'locales' => array_keys($labels),
                    'changed_fields' => array_keys($section->getChanges()),
                ]);
            DB::connection('app')->afterCommit($this->cache->clear(...));

            return $section;
        });
    }

    /** Require editors to move links away before deleting their container. */
    public function delete(AdminUser $actor, NavigationSection $section): void
    {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::NavigationUpdate), 403);
        DB::connection('app')->transaction(function () use ($actor, $section): void {
            NavigationMenu::lockForEditing();
            $section = NavigationSection::query()->findOrFail($section->id);
            if ($section->items()->exists()) {
                throw ValidationException::withMessages(['section' => 'Move or remove its links first.']);
            }
            $section->delete();
            $this->activity->record($actor, AdminUserActivityType::NavigationSectionDeleted,
                'navigation_section', $section->id);
            DB::connection('app')->afterCommit($this->cache->clear(...));
        });
    }
}
