<?php

declare(strict_types=1);

namespace App\Filament\Resources\SeoPages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\ManualSeoPageEditor;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Content\SeoPageSource;
use App\Filament\Resources\SeoPages\Pages\CreateSeoPage;
use App\Filament\Resources\SeoPages\Pages\EditSeoPage;
use App\Filament\Resources\SeoPages\Pages\ListSeoPages;
use App\Models\AdminUser;
use App\Models\Content\SeoPage;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class SeoPageResource extends Resource
{
    protected static ?string $model = SeoPage::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'SEO Pages';

    protected static ?int $navigationSort = 80;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('SEO page')
                ->columns(2)
                ->schema([
                    TextInput::make('source')
                        ->default(SeoPageSource::Manual->value)
                        ->disabled()
                        ->dehydrated(false)
                        ->visibleOn('edit'),
                    TextInput::make('key')
                        ->label('Registry key')
                        ->helperText('Stable technical identifier, for example public.downloads.')
                        ->required()
                        ->maxLength(255)
                        ->regex('/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/')
                        ->unique(table: SeoPage::class, column: 'key', ignoreRecord: true)
                        ->disabledOn('edit')
                        ->dehydrated(),
                    TextInput::make('route_name')
                        ->label('Code-owned route name')
                        ->disabled()
                        ->dehydrated(false)
                        ->visible(fn (?SeoPage $record): bool => $record?->source === SeoPageSource::System),
                    TextInput::make('path')
                        ->label('Existing public path')
                        ->placeholder('/downloads')
                        ->helperText(
                            'Registers an existing default-language path. It does not create a page or route.'
                        )
                        ->required(fn (?SeoPage $record): bool => $record === null)
                        ->maxLength(255)
                        ->regex('/^\/[A-Za-z0-9._~-]+(?:\/[A-Za-z0-9._~-]+)*\/?$/')
                        ->unique(table: SeoPage::class, column: 'path', ignoreRecord: true)
                        ->disabledOn('edit')
                        ->dehydrated()
                        ->visible(fn (?SeoPage $record): bool => $record === null
                            || $record->source === SeoPageSource::Manual),
                    Toggle::make('is_active')->default(true)->required(),
                    Toggle::make('is_indexable')
                        ->default(false)
                        ->helperText(
                            'Enable only after the public path and all intended localized variants exist.'
                        )
                        ->required(),
                ]),
            Tabs::make('SEO translations')
                ->tabs(self::translationTabs())
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('source')->badge()->sortable(),
                TextColumn::make('key')->searchable()->sortable(),
                TextColumn::make('route_name')->searchable(),
                TextColumn::make('path')->searchable(),
                TextColumn::make('is_active')->badge()->sortable(),
                TextColumn::make('is_indexable')->badge()->sortable(),
                TextColumn::make('translations.locale')->label('Locales')->badge(),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active'),
                TernaryFilter::make('is_indexable'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (SeoPage $record): bool => self::canEdit($record)),
                DeleteAction::make()
                    ->visible(fn (SeoPage $record): bool => self::canDelete($record))
                    ->requiresConfirmation()
                    ->modalHeading('Delete manual SEO page?')
                    ->modalDescription(
                        'This removes the registry metadata and all of its translations. '.
                        'The public route itself is not deleted.'
                    )
                    ->using(function (SeoPage $record): bool {
                        app(ManualSeoPageEditor::class)->delete(self::actor(), $record);

                        return true;
                    }),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::ContentSeoView);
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
        return self::permissionChecker()->currentCan(AdminPermissionKey::ContentSeoUpdate);
    }

    public static function canEdit(Model $record): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::ContentSeoUpdate);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof SeoPage
            && $record->source === SeoPageSource::Manual
            && self::permissionChecker()->currentCan(AdminPermissionKey::ContentSeoUpdate);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListSeoPages::route('/'),
            'create' => CreateSeoPage::route('/create'),
            'edit' => EditSeoPage::route('/{record}/edit'),
        ];
    }

    /** @return array<int, Tab> */
    private static function translationTabs(): array
    {
        $tabs = [];

        foreach (app(PublicLocaleRegistry::class)->all() as $locale => $definition) {
            $tabs[] = Tab::make($definition['name'])->schema([
                TextInput::make("translations.{$locale}.seo_title")
                    ->label('SEO title')
                    ->helperText(fn (Get $get): string => self::fallbackHelper(
                        $locale,
                        'SEO title',
                        $get(
                            'translations.'.app(PublicLocaleRegistry::class)->fallback().'.seo_title',
                            isAbsolute: true,
                        ),
                    ))
                    ->live(onBlur: true)
                    ->maxLength(255),
                Textarea::make("translations.{$locale}.meta_description")
                    ->label('Meta description')
                    ->helperText(fn (Get $get): string => self::fallbackHelper(
                        $locale,
                        'meta description',
                        $get(
                            'translations.'.app(PublicLocaleRegistry::class)->fallback().'.meta_description',
                            isAbsolute: true,
                        ),
                    ))
                    ->live(onBlur: true)
                    ->maxLength(500)
                    ->rows(4),
            ]);
        }

        return $tabs;
    }

    private static function fallbackHelper(string $locale, string $field, mixed $fallbackValue): string
    {
        $locales = app(PublicLocaleRegistry::class);

        if ($locale === $locales->fallback()) {
            return "Primary fallback {$field} used when another locale is blank.";
        }

        $fallbackName = $locales->get($locales->fallback())['name'];
        $value = is_string($fallbackValue) && trim($fallbackValue) !== ''
            ? ' Current fallback: '.trim($fallbackValue)
            : ' The fallback value is currently empty.';

        return "Leave blank to inherit the {$fallbackName} {$field}.{$value}";
    }

    private static function permissionChecker(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    private static function actor(): AdminUser
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return $actor;
    }
}
