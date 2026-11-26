<?php

declare(strict_types=1);

namespace App\Filament\Resources\DownloadResources;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Downloads\ManageReleases;
use App\Application\Downloads\ReleaseCatalog;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\DownloadResources\Actions\DeleteDownloadResourceAction;
use App\Filament\Resources\DownloadResources\Pages\ListDownloads;
use App\Filament\Resources\DownloadResources\Pages\UploadDownloadPackage;
use App\Filament\Resources\DownloadResources\Pages\ViewDownload;
use App\Models\AdminUser;
use App\Models\Downloads\DownloadResource;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class DownloadResourceResource extends Resource
{
    protected static ?string $model = DownloadResource::class;

    protected static ?string $slug = 'downloads';

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Downloads';

    protected static ?int $navigationSort = 35;

    protected static ?string $modelLabel = 'resource';

    protected static ?string $pluralModelLabel = 'Downloads';

    protected static ?string $recordTitleAttribute = 'name';

    /** Use the panel's standard fields for resource metadata. */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('key')->label('Resource key')->required()->maxLength(80)
                ->placeholder('game-client-windows')
                ->helperText('Use a–z and 0–9, separated by single hyphens, e.g. game-client-windows. '
                    .'Up to 80 characters. The key is permanent and appears in the download URL.')
                ->visible(fn (?DownloadResource $record): bool => $record === null),
            TextEntry::make('resource_key')->label('Resource key')
                ->state(fn (?DownloadResource $record): ?string => $record?->key)
                ->visible(fn (?DownloadResource $record): bool => $record !== null),
            TextInput::make('name')->required()->maxLength(255),
            Textarea::make('description')->maxLength(10000)->columnSpanFull(),
        ]);
    }

    /** List resources and provide entry points for uploads and release management. */
    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')
            ->modifyQueryUsing(fn (Builder $query): Builder => app(ReleaseCatalog::class)->withReleaseSummary($query))
            ->emptyStateHeading('No download resources yet')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('key')->label('Resource key')->searchable()->sortable(),
                TextColumn::make('releases_count')->label('Releases')->counts('releases')->sortable(),
                TextColumn::make('current_version')->label('Current Version')->placeholder('—'),
                TextColumn::make('latest_published_at')->label('Published at')
                    ->dateTime('Y-m-d H:i \U\T\C', timezone: 'UTC')->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('latest_published_at IS NULL')
                        ->orderBy('latest_published_at', $direction)),
                TextColumn::make('next_scheduled_at')->label('Scheduled at')
                    ->dateTime('Y-m-d H:i \U\T\C', timezone: 'UTC')->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('next_scheduled_at IS NULL')
                        ->orderBy('next_scheduled_at', $direction)),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->recordActions([ViewAction::make(), DeleteDownloadResourceAction::make()->label('Delete')]);
    }

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::DownloadsView);
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canCreate(): bool
    {
        return self::canViewAny() && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::DownloadsEdit);
    }

    public static function canEdit(Model $record): bool
    {
        return self::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof DownloadResource && self::canEdit($record)
            && app(ManageReleases::class)->isResourceDeletable($record);
    }

    public static function canUploadNewVersion(): bool
    {
        return self::canCreate() && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::DownloadsUpload);
    }

    public static function canUploadToDraft(): bool
    {
        return self::canViewAny()
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::DownloadsUpload);
    }

    /** Attach application validation errors to the fields in the active Filament modal. */
    public static function saveFromPanel(?int $id, array $data, string $statePath): DownloadResource
    {
        $actor = app(AdminPermissionChecker::class)->currentAdminUser();
        abort_unless($actor instanceof AdminUser, 403);

        try {
            return app(ManageReleases::class)->saveResource($actor, $id, $data);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[$statePath === '' ? $field : "{$statePath}.{$field}"] = $messages;
            }

            throw ValidationException::withMessages($errors);
        } catch (QueryException $exception) {
            report($exception);
            Notification::make()->danger()->title('Could not save the resource')
                ->body('The save failed. Your changes are still in the form. Try again.')->send();

            throw new Halt;
        }
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListDownloads::route('/'),
            'upload' => UploadDownloadPackage::route('/upload'),
            'view' => ViewDownload::route('/{record}'),
        ];
    }
}
