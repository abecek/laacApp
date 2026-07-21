<?php

declare(strict_types=1);

namespace App\Filament\Resources\Announcements;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\AnnouncementEditor;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Content\AnnouncementTone;
use App\Filament\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Resources\Announcements\Pages\EditAnnouncement;
use App\Filament\Resources\Announcements\Pages\ListAnnouncements;
use App\Models\AdminUser;
use App\Models\Content\Announcement;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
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
class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 50;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Publication')->columns(2)->schema([
                Select::make('tone')->options(self::toneOptions())
                    ->default(AnnouncementTone::Info->value)->required(),
                TextInput::make('external_url')->label('Link URL')->url()->maxLength(2048),
                DateTimePicker::make('starts_at')->seconds(false),
                DateTimePicker::make('ends_at')->seconds(false)->after('starts_at'),
                Toggle::make('is_active')->default(false),
                Toggle::make('is_dismissible')->default(true),
            ]),
            Tabs::make('Translations')->tabs(self::translationTabs())->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('translations'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('translations.title')->label('Titles')->listWithLineBreaks()->searchable(),
                TextColumn::make('tone')->badge()->sortable(),
                IconColumn::make('is_active')->boolean()->sortable(),
                TextColumn::make('starts_at')->dateTime()->sortable()->placeholder('Immediately'),
                TextColumn::make('ends_at')->dateTime()->sortable()->placeholder('No expiry'),
            ])
            ->filters([SelectFilter::make('tone')->options(self::toneOptions())])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->using(function (Announcement $record): bool {
                    app(AnnouncementEditor::class)->delete(self::actor(), $record);

                    return true;
                }),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissions()->currentCan(AdminPermissionKey::AnnouncementsView);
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
        return self::permissions()->currentCan(AdminPermissionKey::AnnouncementsCreate);
    }

    public static function canEdit(Model $record): bool
    {
        return self::permissions()->currentCan(AdminPermissionKey::AnnouncementsUpdate);
    }

    public static function canDelete(Model $record): bool
    {
        return self::permissions()->currentCan(AdminPermissionKey::AnnouncementsDelete);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListAnnouncements::route('/'),
            'create' => CreateAnnouncement::route('/create'),
            'edit' => EditAnnouncement::route('/{record}/edit'),
        ];
    }

    /** @return array<int, Tab> */
    private static function translationTabs(): array
    {
        $tabs = [];
        foreach (app(PublicLocaleRegistry::class)->all() as $locale => $definition) {
            $tabs[] = Tab::make($definition['name'])->schema([
                TextInput::make("translations.{$locale}.title")->label('Title')->maxLength(255),
                Textarea::make("translations.{$locale}.message")->label('Message')->maxLength(2000)->rows(4),
                TextInput::make("translations.{$locale}.link_label")->label('Link label')->maxLength(255),
            ]);
        }

        return $tabs;
    }

    /** @return array<string, string> */
    private static function toneOptions(): array
    {
        return [
            AnnouncementTone::Info->value => 'Info',
            AnnouncementTone::Success->value => 'Success',
            AnnouncementTone::Warning->value => 'Warning',
            AnnouncementTone::Danger->value => 'Danger',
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
