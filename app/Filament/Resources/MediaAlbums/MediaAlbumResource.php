<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAlbums;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\MediaAlbumEditor;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\MediaAlbums\Pages\CreateMediaAlbum;
use App\Filament\Resources\MediaAlbums\Pages\EditMediaAlbum;
use App\Filament\Resources\MediaAlbums\Pages\ListMediaAlbums;
use App\Models\AdminUser;
use App\Models\Content\MediaAlbum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class MediaAlbumResource extends Resource
{
    protected static ?string $model = MediaAlbum::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Media Albums';

    protected static ?int $navigationSort = 70;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Album')->schema([
                TextInput::make('name')->required()->maxLength(255),
            ]),
            View::make('filament.resources.media-albums.asset-manager')
                ->visibleOn('edit')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('assets_count')->label('Assets')->counts('assets')->sortable(),
                IconColumn::make('gallery_published')->label('Gallery published')->boolean(),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('Deleting this album will not delete its Media Library assets.')
                    ->using(function (MediaAlbum $record): bool {
                        app(MediaAlbumEditor::class)->delete(self::actor(), $record);

                        return true;
                    }),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissions()->currentCan(AdminPermissionKey::ContentMediaView);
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
        return self::permissions()->currentCan(AdminPermissionKey::ContentMediaUpdate);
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
            'index' => ListMediaAlbums::route('/'),
            'create' => CreateMediaAlbum::route('/create'),
            'edit' => EditMediaAlbum::route('/{record}/edit'),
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
