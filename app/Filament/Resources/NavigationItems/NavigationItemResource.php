<?php

declare(strict_types=1);

namespace App\Filament\Resources\NavigationItems;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\NavigationItemEditor;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Content\ContentType;
use App\Domain\Content\NavigationAudience;
use App\Domain\Content\NavigationLinkType;
use App\Filament\Resources\NavigationItems\Pages\CreateNavigationItem;
use App\Filament\Resources\NavigationItems\Pages\EditNavigationItem;
use App\Filament\Resources\NavigationItems\Pages\ListNavigationItems;
use App\Filament\Resources\NavigationItems\Pages\PreviewNavigation;
use App\Models\AdminUser;
use App\Models\Content\ContentEntry;
use App\Models\Content\NavigationItem;
use App\Models\Content\NavigationMenu;
use App\Models\Content\NavigationSection;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class NavigationItemResource extends Resource
{
    protected static ?string $model = NavigationItem::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Navigation';

    protected static ?int $navigationSort = 30;

    protected static ?string $pluralModelLabel = 'Navigation';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Placement')->columns(2)->schema([
                TextInput::make('key')
                    ->label('Stable key')
                    ->helperText('Technical identity, for example topbar.home.')
                    ->regex('/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/')
                    ->maxLength(100)
                    ->required()
                    ->disabledOn('edit')
                    ->dehydrated(),
                Select::make('navigation_menu_id')
                    ->label('Region')
                    ->options(fn (): array => NavigationMenu::query()
                        ->orderBy('id')
                        ->pluck('name', 'id')
                        ->all())
                    ->default(function (): ?int {
                        $region = request()->query('region');

                        return is_string($region) ? NavigationMenu::query()->where('key', $region)->first()?->id : null;
                    })
                    ->required()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('navigation_section_id', null);
                        $set('parent_id', null);
                    })
                    ->live(),
                Select::make('navigation_section_id')
                    ->label('Section or panel')
                    ->options(fn (Get $get): array => self::sectionOptions($get('navigation_menu_id')))
                    ->visible(fn (Get $get): bool => self::supportsSections($get('navigation_menu_id')))
                    ->required(fn (Get $get): bool => self::supportsSections($get('navigation_menu_id')))
                    ->afterStateUpdated(fn (Set $set) => $set('parent_id', null))
                    ->live(),
                Select::make('parent_id')
                    ->label('Parent item')
                    ->options(fn (Get $get, ?NavigationItem $record): array => self::parentOptions(
                        $get('navigation_menu_id'), $get('navigation_section_id'), $record,
                    ))
                    ->searchable()
                    ->placeholder('Top level'),
                TextInput::make('sort_order')->numeric()->minValue(0)->default(0)->required(),
                Select::make('audience')->options(self::audienceOptions())
                    ->default(NavigationAudience::Everyone->value)->required(),
                Toggle::make('is_active')->default(true),
                Toggle::make('open_in_new_tab')->default(false),
            ]),
            Section::make('Target')->columns(2)->schema([
                Select::make('link_type')->options(self::linkTypeOptions())
                    ->default(NavigationLinkType::SystemRoute->value)->required()->live(),
                Select::make('route_name')->options(self::systemRouteOptions())->searchable()
                    ->visible(fn (Get $get): bool => $get('link_type') === NavigationLinkType::SystemRoute->value),
                Select::make('content_entry_id')
                    ->label('CMS Page')
                    ->options(self::pageOptions())
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('link_type') === NavigationLinkType::CmsPage->value),
                TextInput::make('external_url')->url()->maxLength(2048)
                    ->visible(fn (Get $get): bool => $get('link_type') === NavigationLinkType::ExternalUrl->value),
            ]),
            Tabs::make('Labels')->tabs(self::translationTabs())->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['menu', 'section', 'translations']))
            ->defaultSort('sort_order')
            ->reorderable('sort_order', fn (ListNavigationItems $livewire): bool => $livewire->hasOrderingScope())
            ->authorizeReorder(self::canCreate())
            ->columns([
                TextColumn::make('translations.label')->label('Labels')->listWithLineBreaks()->searchable(),
                TextColumn::make('menu.name')->label('Region')->sortable(),
                TextColumn::make('section_label')->label('Section or panel')
                    ->state(fn (NavigationItem $record): ?string => self::sectionLabel($record->section)),
                TextColumn::make('link_type')->badge()->sortable(),
                TextColumn::make('audience')->badge()->sortable(),
                TextColumn::make('sort_order')->sortable(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('ordering_scope')->label('Reorder within')
                    ->options(fn (ListNavigationItems $livewire): array => self::orderingScopes($livewire->activeTab))
                    ->query(function (Builder $query, array $data): Builder {
                        if (! preg_match('/^(\d+):(\d+):(\d+)$/D', (string) ($data['value'] ?? ''), $match)) {
                            return $query;
                        }

                        return $query->where('navigation_menu_id', (int) $match[1])
                            ->where('navigation_section_id', (int) $match[2] ?: null)
                            ->where('parent_id', (int) $match[3] ?: null);
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->using(self::deleteFromPanel(...)),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissions()->currentCan(AdminPermissionKey::NavigationView);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return self::canAccess();
    }

    public static function canCreate(): bool
    {
        return self::permissions()->currentCan(AdminPermissionKey::NavigationUpdate);
    }

    public static function canEdit(Model $record): bool
    {
        return self::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return self::canCreate();
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListNavigationItems::route('/'),
            'create' => CreateNavigationItem::route('/create'),
            'preview' => PreviewNavigation::route('/preview'),
            'edit' => EditNavigationItem::route('/{record}/edit'),
        ];
    }

    /** @return array<int, Tab> */
    private static function translationTabs(): array
    {
        $tabs = [];
        foreach (app(PublicLocaleRegistry::class)->all() as $locale => $definition) {
            $tabs[] = Tab::make($definition['name'])->schema([
                TextInput::make("translations.{$locale}.label")->label('Label')->maxLength(255),
            ]);
        }

        return $tabs;
    }

    /** @return array<int|string, string> */
    private static function parentOptions(mixed $menuId, mixed $sectionId, ?NavigationItem $record): array
    {
        if (! is_numeric($menuId)) {
            return [];
        }

        return NavigationItem::query()
            ->where('navigation_menu_id', (int) $menuId)
            ->where('navigation_section_id', is_numeric($sectionId) ? (int) $sectionId : null)
            ->whereNull('parent_id')
            ->when($record !== null, fn (Builder $query) => $query->whereKeyNot($record?->id))
            ->with('translations')
            ->get()
            ->mapWithKeys(fn (NavigationItem $item): array => [
                $item->getKey() => (string) ($item->translations->pluck('label')->first()
                    ?: "Item #{$item->getKey()}"),
            ])->all();
    }

    /** @return array<int, string> */
    private static function sectionOptions(mixed $menuId): array
    {
        return NavigationSection::query()->where('navigation_menu_id', is_numeric($menuId) ? (int) $menuId : null)
            ->orderBy('sort_order')->orderBy('id')->get()->mapWithKeys(
                fn (NavigationSection $section): array => [$section->id => self::sectionLabel($section) ?? ''],
            )->all();
    }

    private static function supportsSections(mixed $menuId): bool
    {
        return is_numeric($menuId) && NavigationMenu::query()->find((int) $menuId)?->supportsSections() === true;
    }

    public static function sectionLabel(?NavigationSection $section): ?string
    {
        $labels = $section->labels ?? [];
        $locales = app(PublicLocaleRegistry::class);

        return $labels[$locales->default()] ?? $labels[$locales->fallback()] ?? array_values($labels)[0] ?? null;
    }

    /** Limit drag and drop to one list of siblings, including nested links. */
    private static function orderingScopes(?string $region): array
    {
        $menu = NavigationMenu::query()->where('key', $region)->with(['sections', 'items.translations'])->first();
        if ($menu === null) {
            return [];
        }
        $options = $menu->supportsSections() ? [] : ["{$menu->id}:0:0" => $menu->name];
        foreach ($menu->sections->sortBy('sort_order') as $section) {
            $options["{$menu->id}:{$section->id}:0"] = self::sectionLabel($section) ?? '';
        }
        $items = $menu->items->groupBy('parent_id');
        foreach ($items->get('') ?? [] as $item) {
            if ($items->has($item->id)) {
                $sectionId = $item->navigation_section_id ?? 0;
                $label = $item->translations->first()->label ?? $item->key;
                $options["{$menu->id}:{$sectionId}:{$item->id}"] = 'Children of '.$label;
            }
        }

        return $options;
    }

    public static function deleteFromPanel(NavigationItem $record): bool
    {
        try {
            app(NavigationItemEditor::class)->delete(self::actor(), $record);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return false;
        }

        return true;
    }

    /** @return array<int|string, string> */
    private static function pageOptions(): array
    {
        return ContentEntry::query()
            ->where('type', ContentType::Page->value)
            ->with('translations')
            ->get()
            ->mapWithKeys(fn (ContentEntry $page): array => [
                $page->getKey() => (string) ($page->translations->pluck('title')->first()
                    ?: "Page #{$page->getKey()}"),
            ])->all();
    }

    /** @return array<string, string> */
    private static function systemRouteOptions(): array
    {
        return collect(config('navigation.system_routes', []))
            ->mapWithKeys(fn (string $route): array => [$route => $route])
            ->all();
    }

    /** @return array<string, string> */
    private static function linkTypeOptions(): array
    {
        return [
            NavigationLinkType::SystemRoute->value => 'System route',
            NavigationLinkType::CmsPage->value => 'CMS Page',
            NavigationLinkType::ExternalUrl->value => 'External URL',
        ];
    }

    /** @return array<string, string> */
    private static function audienceOptions(): array
    {
        return [
            NavigationAudience::Everyone->value => 'Everyone',
            NavigationAudience::Guest->value => 'Guests',
            NavigationAudience::Authenticated->value => 'Authenticated users',
        ];
    }

    private static function permissions(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    private static function actor(): AdminUser
    {
        $actor = self::permissions()->currentAdminUser();
        abort_unless($actor instanceof AdminUser, 403);

        return $actor;
    }
}
