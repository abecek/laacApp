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
use App\Models\AdminUser;
use App\Models\Content\ContentEntry;
use App\Models\Content\NavigationItem;
use App\Models\Content\NavigationMenu;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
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

    protected static ?int $navigationSort = 40;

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
                    ->label('Menu')
                    ->options(fn (): array => NavigationMenu::query()
                        ->orderBy('id')
                        ->pluck('name', 'id')
                        ->all())
                    ->required()
                    ->live(),
                Select::make('parent_id')
                    ->label('Parent item')
                    ->options(fn (Get $get): array => self::parentOptions($get('navigation_menu_id')))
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
            ->modifyQueryUsing(fn ($query) => $query->with(['menu', 'translations']))
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->authorizeReorder(self::canCreate())
            ->afterReordering(function (): void {
                app(NavigationItemEditor::class)->recordReorder(self::actor());
            })
            ->columns([
                TextColumn::make('translations.label')->label('Labels')->listWithLineBreaks()->searchable(),
                TextColumn::make('menu.name')->label('Menu')->sortable(),
                TextColumn::make('link_type')->badge()->sortable(),
                TextColumn::make('audience')->badge()->sortable(),
                TextColumn::make('sort_order')->sortable(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('navigation_menu_id')->label('Menu')
                    ->options(fn (): array => NavigationMenu::query()->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->using(function (NavigationItem $record): bool {
                    app(NavigationItemEditor::class)->delete(self::actor(), $record);

                    return true;
                }),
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
    private static function parentOptions(mixed $menuId): array
    {
        if (! is_numeric($menuId)) {
            return [];
        }

        return NavigationItem::query()
            ->where('navigation_menu_id', (int) $menuId)
            ->whereNull('parent_id')
            ->with('translations')
            ->get()
            ->mapWithKeys(fn (NavigationItem $item): array => [
                $item->getKey() => (string) ($item->translations->pluck('label')->first()
                    ?: "Item #{$item->getKey()}"),
            ])->all();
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
