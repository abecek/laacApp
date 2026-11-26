<?php

declare(strict_types=1);

namespace App\Filament\Resources\NavigationSections;

use App\Application\Content\NavigationSectionEditor;
use App\Application\Localization\PublicLocaleRegistry;
use App\Filament\Resources\NavigationItems\NavigationItemResource;
use App\Filament\Resources\NavigationSections\Pages\ListNavigationSections;
use App\Models\AdminUser;
use App\Models\Content\NavigationMenu;
use App\Models\Content\NavigationSection;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class NavigationSectionResource extends Resource
{
    protected static ?string $model = NavigationSection::class;

    protected static ?string $modelLabel = 'section or panel';

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Navigation sections';

    protected static ?int $navigationSort = 31;

    public static function form(Schema $schema): Schema
    {
        $fields = [
            Select::make('navigation_menu_id')->label('Region')->required()->disabledOn('edit')->dehydrated()
                ->options(fn (): array => NavigationMenu::query()->whereIn('key', ['sidebar', 'right_sidebar'])
                    ->pluck('name', 'id')->all()),
            TextInput::make('sort_order')->label('Order')->numeric()->minValue(0)->default(10)->required(),
            Toggle::make('is_active')->label('Visible')->default(true),
        ];
        foreach (app(PublicLocaleRegistry::class)->all() as $code => $locale) {
            $fields[] = TextInput::make('labels.'.$code)->label($locale['name'].' label')->maxLength(255);
        }

        return $schema->components($fields);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with('menu')->withCount('items'))
            ->defaultSort('sort_order')->columns([
                TextColumn::make('label')->state(NavigationItemResource::sectionLabel(...)),
                TextColumn::make('menu.name')->label('Region')->sortable(),
                TextColumn::make('items_count')->label('Links'),
                TextColumn::make('sort_order')->label('Order')->sortable(),
                IconColumn::make('is_active')->label('Visible')->boolean(),
            ])->recordActions([
                EditAction::make()->using(function (
                    NavigationSection $record,
                    array $data,
                    ListNavigationSections $livewire,
                ): NavigationSection {
                    $schema = $livewire->getSchema($livewire->getMountedActionSchemaName() ?? '');

                    return self::save($record, $data, $schema?->getStatePath() ?? '');
                }),
                DeleteAction::make()->using(function (NavigationSection $record): bool {
                    try {
                        app(NavigationSectionEditor::class)->delete(self::actor(), $record);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        return false;
                    }

                    return true;
                }),
            ]);
    }

    public static function canViewAny(): bool
    {
        return NavigationItemResource::canViewAny();
    }

    public static function canCreate(): bool
    {
        return self::canViewAny() && NavigationItemResource::canCreate();
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof NavigationSection && self::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof NavigationSection && self::canCreate();
    }

    public static function getPages(): array
    {
        return ['index' => ListNavigationSections::route('/')];
    }

    /** Map service validation to the active action modal. */
    public static function save(?NavigationSection $section, array $data, string $statePath): NavigationSection
    {
        try {
            return app(NavigationSectionEditor::class)->save(self::actor(), $section, $data);
        } catch (ValidationException $exception) {
            $messages = [];
            foreach ($exception->errors() as $key => $errors) {
                $messages[$statePath === '' ? $key : $statePath.'.'.$key] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    private static function actor(): AdminUser
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return $actor;
    }
}
