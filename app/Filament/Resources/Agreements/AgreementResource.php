<?php

declare(strict_types=1);

namespace App\Filament\Resources\Agreements;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Consent\AgreementStatus;
use App\Filament\Forms\Components\RichEditor\RichTextEditorFactory;
use App\Filament\Resources\Agreements\Pages\CreateAgreementVersion;
use App\Filament\Resources\Agreements\Pages\EditAgreementVersion;
use App\Filament\Resources\Agreements\Pages\ListAgreementVersions;
use App\Models\Consent\Agreement;
use App\Models\Consent\AgreementVersion;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class AgreementResource extends Resource
{
    protected static ?string $model = AgreementVersion::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Agreements';

    protected static ?string $modelLabel = 'agreement version';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Agreement version')
                ->columns(2)
                ->schema([
                    Select::make('agreement_id')
                        ->label('Agreement')
                        ->options(fn (): array => Agreement::query()
                            ->orderBy('sort_order')
                            ->pluck('key', 'id')
                            ->all())
                        ->required()
                        ->disabledOn('edit')
                        ->dehydrated(),
                    TextInput::make('version')
                        ->required()
                        ->maxLength(64)
                        ->disabledOn('edit')
                        ->dehydrated(),
                ]),
            Tabs::make('Translations')
                ->tabs(self::translationTabs())
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['agreement', 'translations']))
            ->columns([
                TextColumn::make('agreement.key')->label('Agreement')->searchable()->sortable(),
                TextColumn::make('version')->searchable()->sortable(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('published_at')->dateTime()->sortable(),
                TextColumn::make('translations.locale')->label('Locales')->badge(),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    AgreementStatus::Inactive->value => 'Draft',
                    AgreementStatus::Active->value => 'Published',
                ]),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissions()->currentCan(AdminPermissionKey::AgreementsView);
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
        return self::permissions()->currentCan(AdminPermissionKey::AgreementsCreate);
    }

    public static function canEdit(Model $record): bool
    {
        if (! $record instanceof AgreementVersion) {
            return false;
        }

        if ($record->status === AgreementStatus::Active && $record->published_at?->isPast()) {
            return self::canAccess();
        }

        return self::permissions()->currentCan(AdminPermissionKey::AgreementsUpdate);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListAgreementVersions::route('/'),
            'create' => CreateAgreementVersion::route('/create'),
            'edit' => EditAgreementVersion::route('/{record}/edit'),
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
                    ->disabled(fn (?AgreementVersion $record): bool => self::publishedEditIsForbidden($record)),
                RichTextEditorFactory::make(
                    statePath: "translations.{$locale}.body",
                    locale: $locale,
                    allowImageUploads: true,
                )->disabled(fn (?AgreementVersion $record): bool => self::publishedEditIsForbidden($record)),
            ]);
        }

        return $tabs;
    }

    private static function permissions(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    private static function publishedEditIsForbidden(?AgreementVersion $version): bool
    {
        return $version?->status === AgreementStatus::Active
            && ! self::permissions()->currentCan(AdminPermissionKey::AgreementsPublishedUpdate);
    }
}
