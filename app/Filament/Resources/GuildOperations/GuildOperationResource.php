<?php

declare(strict_types=1);

namespace App\Filament\Resources\GuildOperations;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GuildOperations\Pages\ListGuildOperations;
use App\Filament\Tables\Columns\CopyableIdentifierColumn;
use App\Filament\Tables\Columns\JsonDataColumn;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\GameGuild\GuildOperation;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use UnitEnum;

/**
 * A global read-only journal includes ambiguous creations that have no local guild yet.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class GuildOperationResource extends Resource
{
    protected static ?string $model = GuildOperation::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Guild Operations';

    protected static ?int $navigationSort = 35;

    /** @return Builder<GuildOperation> */
    public static function getEloquentQuery(): Builder
    {
        $scope = app(GuildConfiguration::class)->scope();

        return GuildOperation::query()->where($scope)->with([
            'user', 'admin', 'guild' => function (Relation $relation) use ($scope): void {
                $relation->where($scope);
            },
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('operation_key')->label('Operation key')->searchable()->copyable()
                ->state(fn (GuildOperation $record): ?string => ($record->payload['bridge_id'] ?? null)
                    === $record->operation_key ? null : $record->operation_key)
                ->placeholder('—'),
            CopyableIdentifierColumn::bridgeCommand('payload.bridge_id'),
            TextColumn::make('action')->badge(), TextColumn::make('state')->badge(),
            TextColumn::make('payload.name')->label('Guild name')
                ->default(fn (GuildOperation $record): ?string => $record->guild?->name)
                ->url(fn (GuildOperation $record): ?string => $record->guild !== null
                    && GameGuildResource::canView($record->guild)
                    ? GameGuildResource::getUrl('view', ['record' => $record->guild]) : null),
            TextColumn::make('payload.character_id')->label('TFS character ID'),
            TextColumn::make('payload.external_guild_id')->label('TFS guild ID'),
            ...GuildOperationColumns::actors(),
            ReasonColumn::make('reason'),
            JsonDataColumn::make('payload')->label('Data'),
            TextColumn::make('created_at')->label('Created (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->filters([
            SelectFilter::make('state')->options(['prepared' => 'Prepared', 'unknown' => 'Requires verification',
                'game_committed' => 'Game committed', 'confirmed' => 'Confirmed', 'failed' => 'Failed']),
            SelectFilter::make('action')->options(['create' => 'Create', 'settings' => 'Settings',
                'avatar_update' => 'Avatar update', 'avatar_remove' => 'Avatar removal',
                'recruitment_application' => 'Application', 'recruitment_invitation' => 'Invitation',
                'recruitment_cancel' => 'Cancellation', 'recruitment_reject' => 'Rejection',
                'recruitment_approve_invitation' => 'Invitation approval']),
        ])->defaultSort('id', 'desc')->paginated([10, 25, 50]);
    }

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameGuildsView);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListGuildOperations::route('/')];
    }
}
