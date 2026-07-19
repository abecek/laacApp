<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentEntries;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\ContentEntryEditor;
use App\Application\Content\ContentMediaConfiguration;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Content\ContentStatus;
use App\Domain\Content\ContentType;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Resources\ContentEntries\Pages\CreateContentEntry;
use App\Filament\Resources\ContentEntries\Pages\EditContentEntry;
use App\Filament\Resources\ContentEntries\Pages\ListContentEntries;
use App\Models\AdminUser;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentEntry;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class ContentEntryResource extends Resource
{
    protected static ?string $model = ContentEntry::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'News & Changelog';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Publishing')
                ->columns(2)
                ->schema([
                    Select::make('type')
                        ->options(self::typeOptions())
                        ->required()
                        ->live()
                        ->disabledOn('edit')
                        ->dehydrated(),
                    Select::make('category_id')
                        ->label('Category')
                        ->options(fn (Get $get): array => self::categoryOptions($get('type')))
                        ->searchable()
                        ->preload(),
                    Select::make('base_locale')
                        ->options(self::localeOptions())
                        ->default(app(PublicLocaleRegistry::class)->default())
                        ->required(),
                    Select::make('status')
                        ->options(self::allStatusOptions())
                        ->default(ContentStatus::Draft->value)
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                            if ($state === ContentStatus::Published->value && blank($get('published_at'))) {
                                $set('published_at', now()->format('Y-m-d H:i:s'));
                            }
                        })
                        ->helperText(fn (Get $get): string => match ($get('status')) {
                            ContentStatus::Published->value => 'A blank publication time is set to now. Future times require Scheduled.',
                            ContentStatus::Scheduled->value => 'Scheduled content requires a publication time.',
                            default => 'Draft content is never visible publicly.',
                        })
                        ->disabled(fn (): bool => ! self::canPublish())
                        ->dehydrated(),
                    DateTimePicker::make('published_at')
                        ->label('Publication time')
                        ->seconds(false)
                        ->required(fn (Get $get): bool => $get('status') === ContentStatus::Scheduled->value)
                        ->rule(
                            'before_or_equal:now',
                            fn (Get $get): bool => $get('status') === ContentStatus::Published->value,
                        )
                        ->disabled(fn (): bool => ! self::canPublish())
                        ->dehydrated(),
                ]),
            Tabs::make('Translations')
                ->tabs(self::translationTabs())
                ->livewireProperty('contentLocale')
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
                TextColumn::make('type')
                    ->badge()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('translations.locale')
                    ->label('Locales')
                    ->badge(),
                TextColumn::make('category.title')
                    ->label('Category')
                    ->placeholder('None'),
                TextColumn::make('published_at')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('Not scheduled'),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')->options(self::typeOptions()),
                SelectFilter::make('status')->options(self::allStatusOptions()),
                SelectFilter::make('category_id')
                    ->label('Category')
                    ->options(self::allCategoryOptions()),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (ContentEntry $record): bool => ! $record->trashed() && self::canEdit($record)),
                DeleteAction::make()
                    ->visible(fn (ContentEntry $record): bool => ! $record->trashed() && self::canDelete($record))
                    ->using(function (ContentEntry $record): bool {
                        app(ContentEntryEditor::class)->delete(self::actor(), $record);

                        return true;
                    }),
                RestoreAction::make()
                    ->visible(fn (ContentEntry $record): bool => $record->trashed() && self::canDelete($record))
                    ->using(function (ContentEntry $record): bool {
                        app(ContentEntryEditor::class)->restore(self::actor(), $record);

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

    public static function canPublish(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::ContentPublish);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListContentEntries::route('/'),
            'create' => CreateContentEntry::route('/create'),
            'edit' => EditContentEntry::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->with(['translations', 'category.translations']);
    }

    /** @return array<string, string> */
    public static function typeOptions(): array
    {
        return [
            ContentType::News->value => 'News',
            ContentType::Changelog->value => 'Changelog',
        ];
    }

    /** @return array<string, string> */
    public static function allStatusOptions(): array
    {
        return [
            ContentStatus::Draft->value => 'Draft',
            ContentStatus::Scheduled->value => 'Scheduled',
            ContentStatus::Published->value => 'Published',
        ];
    }

    /** @return array<string, string> */
    private static function localeOptions(): array
    {
        $options = [];

        foreach (app(PublicLocaleRegistry::class)->all() as $code => $definition) {
            $options[$code] = $definition['name'];
        }

        return $options;
    }

    /** @return array<string, Tab> */
    private static function translationTabs(): array
    {
        $tabs = [];

        foreach (self::localeOptions() as $locale => $label) {
            $tabs[$locale] = Tab::make($label)
                // Keep nested action paths stable before and after the Tabs view assigns its keyed entries.
                ->key($locale, isInheritable: false)
                ->schema(self::translationFields($locale));
        }

        return $tabs;
    }

    /** @return array<int, mixed> */
    private static function translationFields(string $locale): array
    {
        $mediaConfig = app(ContentMediaConfiguration::class);

        return [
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
            Textarea::make("translations.{$locale}.excerpt")
                ->label('Excerpt')
                ->helperText('Short teaser used in content lists and as the fallback meta description.')
                ->maxLength(5000)
                ->rows(3)
                ->columnSpanFull(),
            RichEditor::make("translations.{$locale}.body")
                ->key("content-body-editor-{$locale}")
                ->label('Body')
                ->extraInputAttributes(['class' => 'laac-content-rich-editor-input'])
                ->tools([
                    EditContentImageAction::tool($locale),
                    EditHtmlSourceAction::tool($locale),
                ])
                ->fileAttachments($mediaConfig->enabled())
                ->fileAttachmentsDisk($mediaConfig->disk())
                ->fileAttachmentsDirectory($mediaConfig->directory())
                ->fileAttachmentsVisibility('public')
                ->fileAttachmentsAcceptedFileTypes($mediaConfig->acceptedMimeTypes())
                ->fileAttachmentsMaxSize($mediaConfig->maxFileSizeKilobytes())
                ->getFileAttachmentUrlUsing(
                    fn (mixed $file): ?string => is_string($file) && $mediaConfig->managesPath($file)
                        ? Storage::disk($mediaConfig->disk())->url($file)
                        : null,
                )
                ->preventFileAttachmentPathTampering(
                    $mediaConfig->enabled(),
                    fn (string $file): bool => $mediaConfig->managesPath($file)
                        && Storage::disk($mediaConfig->disk())->exists($file),
                )
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'strike', 'link'],
                    ['h2', 'h3'],
                    ['alignStart', 'alignCenter', 'alignEnd', 'alignJustify'],
                    ['blockquote', 'code', 'codeBlock', 'bulletList', 'orderedList'],
                    [
                        'horizontalRule',
                        EditContentImageAction::NAME,
                        'undo',
                        'redo',
                        EditHtmlSourceAction::NAME,
                    ],
                ])
                ->columnSpanFull(),
            Section::make('SEO')
                ->columns(2)
                ->schema([
                    TextInput::make("translations.{$locale}.seo_title")
                        ->label('SEO title')
                        ->helperText("Leave blank to use this {$locale} translation's title.")
                        ->maxLength(255),
                    Textarea::make("translations.{$locale}.meta_description")
                        ->label('Meta description')
                        ->helperText("Leave blank to use this {$locale} translation's excerpt.")
                        ->maxLength(500)
                        ->rows(3),
                    Toggle::make("translations.{$locale}.is_indexable")
                        ->label('Indexable')
                        ->default(true),
                ]),
        ];
    }

    /** @return array<int, string> */
    private static function categoryOptions(mixed $type): array
    {
        if (! is_string($type) || ! array_key_exists($type, self::typeOptions())) {
            return [];
        }

        return ContentCategory::query()
            ->with('translations')
            ->where('type', $type)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn (ContentCategory $category): array => [
                $category->getKey() => (string) ($category->title ?? "Category #{$category->getKey()}"),
            ])
            ->all();
    }

    /** @return array<int, string> */
    private static function allCategoryOptions(): array
    {
        return ContentCategory::query()
            ->with('translations')
            ->orderBy('type')
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn (ContentCategory $category): array => [
                $category->getKey() => ucfirst($category->type->value).': '.($category->title ?? "#{$category->getKey()}"),
            ])
            ->all();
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
