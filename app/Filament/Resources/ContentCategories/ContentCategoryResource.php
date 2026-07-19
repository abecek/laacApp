<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentCategories;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\ContentCategoryEditor;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Content\ContentType;
use App\Filament\Resources\ContentCategories\Pages\CreateContentCategory;
use App\Filament\Resources\ContentCategories\Pages\EditContentCategory;
use App\Filament\Resources\ContentCategories\Pages\ListContentCategories;
use App\Models\AdminUser;
use App\Models\Content\ContentCategory;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class ContentCategoryResource extends Resource
{
    protected static ?string $model = ContentCategory::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Categories';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Category')
                ->columns(2)
                ->schema([
                    Select::make('type')
                        ->options(self::typeOptions())
                        ->required()
                        ->disabledOn('edit')
                        ->dehydrated(),
                    TextInput::make('sort_order')
                        ->numeric()
                        ->default(0)
                        ->required()
                        ->minValue(0),
                    Toggle::make('is_active')
                        ->default(true)
                        ->required(),
                ]),
            Tabs::make('Translations')
                ->tabs(self::translationTabs())
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('translations.title')
                    ->label('Titles')
                    ->searchable()
                    ->listWithLineBreaks()
                    ->limitList(3),
                TextColumn::make('type')->badge()->sortable(),
                TextColumn::make('translations.locale')->label('Locales')->badge(),
                TextColumn::make('is_active')->badge()->sortable(),
                TextColumn::make('sort_order')->sortable(),
                TextColumn::make('entries.id')->label('Entries')->counts('entries')->sortable(),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')->options(self::typeOptions()),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (ContentCategory $record): bool => ! $record->trashed() && self::canEdit($record)),
                DeleteAction::make()
                    ->visible(fn (ContentCategory $record): bool => ! $record->trashed() && self::canDelete($record))
                    ->using(function (ContentCategory $record): bool {
                        app(ContentCategoryEditor::class)->delete(self::actor(), $record);

                        return true;
                    }),
                RestoreAction::make()
                    ->visible(fn (ContentCategory $record): bool => $record->trashed() && self::canDelete($record))
                    ->using(function (ContentCategory $record): bool {
                        app(ContentCategoryEditor::class)->restore(self::actor(), $record);

                        return true;
                    }),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::ContentView);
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
        return self::permissionChecker()->currentCan(AdminPermissionKey::ContentCreate);
    }

    public static function canEdit(Model $record): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::ContentUpdate);
    }

    public static function canDelete(Model $record): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::ContentDelete);
    }

    public static function canRestore(Model $record): bool
    {
        return self::canDelete($record);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListContentCategories::route('/'),
            'create' => CreateContentCategory::route('/create'),
            'edit' => EditContentCategory::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->with('translations');
    }

    /** @return array<string, string> */
    public static function typeOptions(): array
    {
        return [
            ContentType::News->value => 'News',
            ContentType::Changelog->value => 'Changelog',
        ];
    }

    /** @return array<int, Tab> */
    private static function translationTabs(): array
    {
        $tabs = [];

        foreach (app(PublicLocaleRegistry::class)->all() as $locale => $definition) {
            $tabs[] = Tab::make($definition['name'])->schema([
                TextInput::make("translations.{$locale}.title")
                    ->label('Title')
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($locale): void {
                        if (! filled($get("translations.{$locale}.slug"))) {
                            $set("translations.{$locale}.slug", Str::slug((string) $state));
                        }
                    }),
                TextInput::make("translations.{$locale}.slug")
                    ->label('Slug')
                    ->maxLength(255)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/'),
                Textarea::make("translations.{$locale}.description")
                    ->label('Description')
                    ->maxLength(5000)
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
        }

        return $tabs;
    }

    private static function permissionChecker(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    private static function actor(): AdminUser
    {
        $actor = self::permissionChecker()->currentAdminUser();
        abort_unless($actor instanceof AdminUser, 403);

        return $actor;
    }
}
