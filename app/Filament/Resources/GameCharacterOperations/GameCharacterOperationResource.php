<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacterOperations;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Admin\ListCharacterOperations;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameCharacterOperations\Pages\ListGameCharacterOperations;
use App\Filament\Tables\Columns\CopyableIdentifierColumn;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\GameBridge\GameBridgeOperation;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.StaticAccess") Filament resource and column factories.
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Shared table for the global and account journals.
 */
final class GameCharacterOperationResource extends Resource
{
    protected static ?string $model = GameBridgeOperation::class;

    protected static ?string $slug = 'game-character-operations';

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Game Characters Operations';

    protected static ?string $pluralModelLabel = 'Game Characters Operations';

    protected static ?int $navigationSort = 22;

    /** @return Builder<GameBridgeOperation> */
    public static function getEloquentQuery(): Builder
    {
        return app(ListCharacterOperations::class)->query();
    }

    /** Reuse the audit columns and filters for both entry points. */
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('operation')->label('Action')->badge()
                ->formatStateUsing(fn (string $state): string => ListCharacterOperations::LABELS[$state] ?? $state),
            CopyableIdentifierColumn::bridgeCommand('id'),
            TextColumn::make('character_name')->label('Character')->placeholder('—')
                ->state(fn (GameBridgeOperation $record): ?string => self::characterName($record))
                ->searchable(query: fn (Builder $query, string $search): Builder => $query
                    ->whereLike('target.name', '%'.$search.'%')
                    ->orWhereLike('game_bridge_operations.payload->old_name', '%'.$search.'%')),
            TextColumn::make('source_character_id')->label('TFS character ID')
                ->state(fn (GameBridgeOperation $record): mixed => self::payload($record)['character_id'] ?? null)
                ->searchable(query: fn (Builder $query, string $search): Builder => $query
                    ->where('game_bridge_operations.payload->character_id', $search)),
            TextColumn::make('operator')->label('Admin')->placeholder('—')
                ->state(fn (GameBridgeOperation $record): ?string => $record->getAttribute('admin_display_name')
                    ?? $record->getAttribute('actor_name') ?? $record->getAttribute('strike_admin_name')),
            TextColumn::make('state')->badge(),
            TextColumn::make('result_code')->label('Result')->placeholder('—'),
            ReasonColumn::make('player_reason')->label('Player-facing reason'),
            ReasonColumn::make('internal_reason')->label('Internal note')
                ->state(fn (GameBridgeOperation $record): ?string => $record->getAttribute('kick_reason')
                    ?? $record->getAttribute('audit_reason')),
            TextColumn::make('created_at')->label('Created (UTC)')->dateTime('Y-m-d H:i:s')->timezone('UTC'),
        ])->filters([
            SelectFilter::make('operation')->options(ListCharacterOperations::LABELS),
        ])->defaultSort('game_bridge_operations.id', 'desc')->paginated([25, 50, 100]);
    }

    public static function canViewAny(): bool
    {
        $permissions = app(AdminPermissionChecker::class);

        return $permissions->currentCan(AdminPermissionKey::PublicUsersView)
            && $permissions->currentCan(AdminPermissionKey::GameCharactersOperationsView);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListGameCharacterOperations::route('/')];
    }

    /** Prefer the original name captured at the time of the command. */
    private static function characterName(GameBridgeOperation $record): ?string
    {
        $payload = self::payload($record);

        return $payload['old_name'] ?? $record->getAttribute('projected_character_name');
    }

    /** @return array<string, mixed> */
    private static function payload(GameBridgeOperation $record): array
    {
        return json_decode($record->payload, true) ?? [];
    }
}
