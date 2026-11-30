<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAssets;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\ContentMediaConfiguration;
use App\Application\Content\Data\MediaAssetUsageData;
use App\Application\Content\MediaAlbumEditor;
use App\Application\Content\MediaAssetEditor;
use App\Application\Content\MediaAssetUrlGenerator;
use App\Application\Content\MediaAssetUsageCatalog;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\MediaAssets\Pages\CreateMediaAsset;
use App\Filament\Resources\MediaAssets\Pages\EditMediaAsset;
use App\Filament\Resources\MediaAssets\Pages\ListMediaAssets;
use App\Filament\Resources\MediaAssets\Support\MediaAssetDetailsViewData;
use App\Models\AdminUser;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class MediaAssetResource extends Resource
{
    protected static ?string $model = MediaAsset::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 60;

    protected static ?string $navigationLabel = 'Media Library';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.resources.media-assets.details')
                ->viewData(fn (MediaAsset $record): array => app(MediaAssetDetailsViewData::class)->for($record))
                ->visibleOn('edit')
                ->columnSpanFull(),
            Section::make('Image')->schema([
                FileUpload::make('upload')
                    ->image()
                    ->acceptedFileTypes(app(ContentMediaConfiguration::class)->acceptedMimeTypes())
                    ->maxSize(app(ContentMediaConfiguration::class)->maxUploadSizeKilobytes())
                    ->storeFiles(false)
                    ->required()
                    ->visibleOn('create'),
                TextInput::make('display_name')->label('Display name')->maxLength(255),
                Toggle::make('gallery_only')->label('Private gallery image')
                    ->helperText('Serve this image only through the gallery after an album publishes it.')
                    ->visibleOn('create'),
                Select::make('album_ids')
                    ->label('Albums')
                    ->options(fn (): array => self::albumOptions())
                    ->multiple()
                    ->searchable()
                    ->preload(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withoutGlobalScopes([SoftDeletingScope::class])
                ->with(['albums', 'uploader', 'variants']))
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('thumbnail')->label('Preview')
                    ->getStateUsing(fn (MediaAsset $record): ?string => app(MediaAssetUrlGenerator::class)
                        ->forAsset($record, 'thumbnail'))
                    ->square()->imageSize(64),
                TextColumn::make('display_name')->label('Name')
                    ->searchable()
                    ->placeholder('Untitled image'),
                TextColumn::make('gallery_only')->label('Storage')->badge()->formatStateUsing(
                    fn (bool $state): string => $state ? 'Private gallery' : 'Editorial',
                ),
                TextColumn::make('albums.name')->label('Albums')->badge()->placeholder('Unfiled'),
                TextColumn::make('mime_type')->label('Type')->badge(),
                TextColumn::make('dimensions')->getStateUsing(
                    fn (MediaAsset $record): string => "{$record->width} × {$record->height}",
                ),
                TextColumn::make('size_bytes')->label('Size')->formatStateUsing(
                    fn (int $state): string => number_format($state / 1024, 1).' KB',
                ),
                TextColumn::make('usage_count')->label('Uses')->getStateUsing(
                    fn (MediaAsset $record): int => app(MediaAssetUsageCatalog::class)->count($record),
                ),
                TextColumn::make('uploader.nickname')->label('Uploaded by')->placeholder('System'),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('albums')
                    ->relationship('albums', 'name', hasEmptyOption: true)
                    ->emptyRelationshipOptionLabel('Unfiled')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('mime_type')->label('Type')->options(fn (): array => self::mimeTypeOptions()),
                Filter::make('created_at')->schema([
                    DatePicker::make('created_from')->label('Uploaded from'),
                    DatePicker::make('created_until')->label('Uploaded until'),
                ])->query(fn (Builder $query, array $data): Builder => self::applyCreatedAtFilter($query, $data)),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->visible(
                    fn (MediaAsset $record): bool => ! $record->trashed() && self::canEdit($record),
                ),
                DeleteAction::make()
                    ->visible(fn (MediaAsset $record): bool => ! $record->trashed() && self::canDelete($record))
                    ->using(function (MediaAsset $record, DeleteAction $action): bool {
                        try {
                            app(MediaAssetEditor::class)->delete(self::actor(), $record);
                        } catch (ValidationException $exception) {
                            $action
                                ->failureNotificationTitle('Image could not be deleted')
                                ->failureNotificationBody(self::deleteFailureBody($record, $exception));

                            return false;
                        }

                        return true;
                    }),
                RestoreAction::make()
                    ->visible(fn (MediaAsset $record): bool => $record->trashed() && self::canDelete($record))
                    ->using(function (MediaAsset $record): bool {
                        app(MediaAssetEditor::class)->restore(self::actor(), $record);

                        return true;
                    }),
            ])
            ->toolbarActions([
                self::albumBulkAction('add_to_album', true),
                self::albumBulkAction('remove_from_album', false),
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
        return self::permissions()->currentCan(AdminPermissionKey::ContentMediaUpload);
    }

    public static function canEdit(Model $record): bool
    {
        return self::permissions()->currentCan(AdminPermissionKey::ContentMediaUpdate);
    }

    public static function canDelete(Model $record): bool
    {
        return self::permissions()->currentCan(AdminPermissionKey::ContentMediaDelete);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListMediaAssets::route('/'),
            'create' => CreateMediaAsset::route('/create'),
            'edit' => EditMediaAsset::route('/{record}/edit'),
        ];
    }

    private static function permissions(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    /** @return array<int, string> */
    private static function albumOptions(): array
    {
        return MediaAlbum::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<string, string> */
    private static function mimeTypeOptions(): array
    {
        return MediaAsset::query()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->distinct()
            ->orderBy('mime_type')
            ->pluck('mime_type', 'mime_type')
            ->all();
    }

    /** @param array<string, mixed> $data */
    private static function applyCreatedAtFilter(Builder $query, array $data): Builder
    {
        return $query
            ->when(
                $data['created_from'] ?? null,
                fn (Builder $query, mixed $date): Builder => $query->whereDate('created_at', '>=', $date),
            )
            ->when(
                $data['created_until'] ?? null,
                fn (Builder $query, mixed $date): Builder => $query->whereDate('created_at', '<=', $date),
            );
    }

    private static function albumBulkAction(string $name, bool $add): BulkAction
    {
        return BulkAction::make($name)
            ->label($add ? 'Add to album' : 'Remove from album')
            ->visible(fn (): bool => self::permissions()->currentCan(AdminPermissionKey::ContentMediaUpdate))
            ->schema([
                Select::make('album_id')->label('Album')->options(fn (): array => self::albumOptions())
                    ->searchable()->preload()->required(),
            ])
            ->action(function (Collection $records, array $data) use ($add): void {
                $album = MediaAlbum::query()->findOrFail($data['album_id']);
                $assetIds = $records
                    ->filter(fn (Model $record): bool => $record instanceof MediaAsset && ! $record->trashed())
                    ->map(fn (Model $record): int => (int) $record->getKey())
                    ->values()
                    ->all();
                $editor = app(MediaAlbumEditor::class);
                $changed = $add
                    ? $editor->addAssets(self::actor(), $album, $assetIds)
                    : $editor->removeAssets(self::actor(), $album, $assetIds);

                Notification::make()
                    ->success()
                    ->title(sprintf(
                        '%d %s %s %s',
                        $changed,
                        $changed === 1 ? 'asset' : 'assets',
                        $add ? 'added to' : 'removed from',
                        $album->name,
                    ))
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    private static function actor(): AdminUser
    {
        $actor = self::permissions()->currentAdminUser();
        abort_unless($actor instanceof AdminUser, 403);

        return $actor;
    }

    private static function deleteFailureBody(
        MediaAsset $record,
        ValidationException $exception,
    ): ?string {
        $message = collect($exception->errors())->flatten()->first();
        $usages = app(MediaAssetUsageCatalog::class)->usages($record);

        if ($usages === []) {
            return is_string($message) ? $message : null;
        }

        $usageCount = count($usages);
        $labels = array_map(
            static fn (MediaAssetUsageData $usage): string => $usage->label,
            array_slice($usages, 0, 3),
        );
        $details = sprintf(
            'Usages: %d. %s: %s.',
            $usageCount,
            $usageCount > 3 ? 'First 3 usages' : 'Used by',
            implode('; ', $labels),
        );

        if ($usageCount > 3) {
            $details .= sprintf(' %d more not shown.', $usageCount - 3);
        }

        return is_string($message) ? $message.' '.$details : $details;
    }
}
