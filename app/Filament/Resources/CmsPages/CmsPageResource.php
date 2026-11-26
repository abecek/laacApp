<?php

declare(strict_types=1);

namespace App\Filament\Resources\CmsPages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\CmsPageEditor;
use App\Application\Downloads\DownloadsPage;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Content\ContentStatus;
use App\Domain\Content\ContentType;
use App\Filament\Forms\Components\RichEditor\RichTextEditorFactory;
use App\Filament\Resources\CmsPages\Pages\CreateCmsPage;
use App\Filament\Resources\CmsPages\Pages\EditCmsPage;
use App\Filament\Resources\CmsPages\Pages\ListCmsPages;
use App\Models\AdminUser;
use App\Models\Content\ContentEntry;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DateTimePicker;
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
use Filament\Support\Icons\Heroicon;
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
class CmsPageResource extends Resource
{
    protected static ?string $model = ContentEntry::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'CMS Pages';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Publishing')->columns(2)->schema([
                Select::make('base_locale')->options(self::localeOptions())
                    ->default(app(PublicLocaleRegistry::class)->default())->required()->live(),
                Select::make('status')->options(self::statusOptions())->default(ContentStatus::Draft->value)
                    ->required()->live()
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                        if ($state === ContentStatus::Published->value && blank($get('published_at'))) {
                            $set('published_at', now()->format('Y-m-d H:i:s'));
                        }
                    })->disabled(fn (): bool => ! self::canPublish())->dehydrated(),
                DateTimePicker::make('published_at')->seconds(false)
                    ->required(fn (Get $get): bool => $get('status') === ContentStatus::Scheduled->value)
                    ->disabled(fn (): bool => ! self::canPublish())->dehydrated(),
            ]),
            Toggle::make('download_library_enabled')->label('Show downloads library')
                ->visible(fn (?ContentEntry $record): bool => $record?->system_key === 'downloads'),
            Tabs::make('Translations')->tabs(self::translationTabs())
                ->livewireProperty('contentLocale')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('translations.title')->label('Titles')->listWithLineBreaks()->searchable(),
            TextColumn::make('status')->badge()->sortable(),
            TextColumn::make('translations.locale')->label('Locales')->badge(),
            TextColumn::make('published_at')->dateTime()->sortable()->placeholder('Not scheduled'),
            TextColumn::make('updated_at')->dateTime()->sortable(),
        ])->filters([SelectFilter::make('status')->options(self::statusOptions()), TrashedFilter::make()])
            ->recordActions([
                EditAction::make()->visible(fn (ContentEntry $record): bool => ! $record->trashed() && self::canEdit($record)),
                DeleteAction::make()->visible(fn (ContentEntry $record): bool => ! $record->trashed() && self::canDelete($record))
                    ->using(function (ContentEntry $record): bool {
                        app(CmsPageEditor::class)->delete(self::actor(), $record);

                        return true;
                    }),
                RestoreAction::make()->visible(fn (ContentEntry $record): bool => $record->trashed() && self::canDelete($record))
                    ->using(function (ContentEntry $record): bool {
                        app(CmsPageEditor::class)->restore(self::actor(), $record);

                        return true;
                    }),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::checker()->currentCan(AdminPermissionKey::ContentPagesView);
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
        return self::checker()->currentCan(AdminPermissionKey::ContentPagesCreate);
    }

    public static function canEdit(Model $record): bool
    {
        return self::checker()->currentCan(AdminPermissionKey::ContentPagesUpdate);
    }

    public static function canDelete(Model $record): bool
    {
        if ($record instanceof ContentEntry && $record->system_key !== null) {
            return false;
        }

        return self::checker()->currentCan(AdminPermissionKey::ContentPagesDelete);
    }

    public static function canRestore(Model $record): bool
    {
        return self::canDelete($record);
    }

    public static function canPublish(): bool
    {
        return self::checker()->currentCan(AdminPermissionKey::ContentPagesPublish);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListCmsPages::route('/'),
            'create' => CreateCmsPage::route('/create'),
            'edit' => EditCmsPage::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class])
            ->where('type', ContentType::Page->value)->with('translations');
    }

    private static function translationTabs(): array
    {
        $tabs = [];
        foreach (self::localeOptions() as $locale => $label) {
            $tabs[$locale] = Tab::make($label)->key($locale, isInheritable: false)->schema([
                TextInput::make("translations.{$locale}.title")->maxLength(255)->live(onBlur: true)
                    ->afterStateUpdated(function (
                        Get $get,
                        Set $set,
                        ?string $state,
                        ?ContentEntry $record,
                    ) use ($locale): void {
                        if ($record?->system_key !== DownloadsPage::KEY
                            && $locale === $get('base_locale')
                            && ! filled($get("translations.{$locale}.slug"))) {
                            $set("translations.{$locale}.slug", Str::slug((string) $state));
                        }
                    }),
                TextInput::make("translations.{$locale}.slug")
                    ->hintIcon(
                        fn (?ContentEntry $record): ?Heroicon => $record?->system_key === DownloadsPage::KEY
                            ? null
                            : Heroicon::OutlinedInformationCircle,
                        tooltip: fn (Get $get): string => $locale === $get('base_locale')
                            ? 'Translations with an empty slug use this slug.'
                            : 'Leave blank to use the base language slug. You can also enter a custom slug.',
                    )
                    ->placeholder(fn (?ContentEntry $record): ?string => $record?->system_key === DownloadsPage::KEY
                        ? DownloadsPage::KEY
                        : null)
                    ->readOnly(fn (?ContentEntry $record): bool => $record?->system_key === DownloadsPage::KEY)
                    ->dehydrated(fn (?ContentEntry $record): bool => $record?->system_key !== DownloadsPage::KEY)
                    ->maxLength(255)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/'),
                RichTextEditorFactory::forCmsPage("translations.{$locale}.body", $locale),
                Section::make('SEO')->columns(2)->schema([
                    TextInput::make("translations.{$locale}.seo_title")->maxLength(255),
                    Textarea::make("translations.{$locale}.meta_description")
                        ->maxLength(500)
                        ->rows(3),
                    Toggle::make("translations.{$locale}.is_indexable")->default(true),
                ]),
            ]);
        }

        return $tabs;
    }

    private static function localeOptions(): array
    {
        return collect(app(PublicLocaleRegistry::class)->all())->mapWithKeys(
            fn (array $definition, string $code): array => [$code => $definition['name']],
        )->all();
    }

    private static function statusOptions(): array
    {
        return [
            ContentStatus::Draft->value => 'Draft',
            ContentStatus::Scheduled->value => 'Scheduled',
            ContentStatus::Published->value => 'Published',
        ];
    }

    private static function checker(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    private static function actor(): AdminUser
    {
        $actor = self::checker()->currentAdminUser();
        abort_unless($actor instanceof AdminUser, 403);

        return $actor;
    }
}
