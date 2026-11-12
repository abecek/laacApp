<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameBridgeOperations;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameBridgeOperations\Pages\ListGameBridgeOperations;
use App\Filament\Tables\Columns\JsonDataColumn;
use App\Models\GameBridge\GameBridgeOperation;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use UnitEnum;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.UnusedFormalParameter") */
final class GameBridgeOperationResource extends Resource
{
    protected static ?string $model = GameBridgeOperation::class;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Game Bridge Operations';

    protected static ?int $navigationSort = 60;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label('Command')->copyable()->searchable(),
            TextColumn::make('operation')->searchable(), TextColumn::make('state')->badge(),
            TextColumn::make('result_code'), TextColumn::make('last_error')->limit(50)
                ->tooltip(fn (GameBridgeOperation $record): ?string => $record->last_error),
            JsonDataColumn::make('payload')->label('Data')
                ->state(fn (GameBridgeOperation $record): string => $record->payload),
            JsonDataColumn::make('result_payload')->label('Result'),
            TextColumn::make('created_at')->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextColumn::make('finalized_at')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->filters([SelectFilter::make('state')->options(['prepared' => 'Prepared', 'queued' => 'Queued',
            'unknown' => 'Requires verification', 'applied' => 'Applied in game', 'rejected' => 'Rejected'])])
            ->defaultSort('created_at', 'desc')->paginated([25, 50, 100]);
    }

    /** @throws QueryException If the current admin's identity, roles or status-view permission cannot be read. */
    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::SystemStatusView);
    }

    /**
     * Ban envelopes contain private reasons; technical status permission must not disclose moderation data.
     *
     * @return Builder<GameBridgeOperation>
     *
     * @throws QueryException If the current administrator's permissions cannot be read.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = GameBridgeOperation::query();
        if (! app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameBansView)) {
            $query->whereNotIn('operation', ['account.ban.impose.v1', 'account.ban.shorten.v1', 'account.ban.lift.v1']);
        }

        return $query;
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
        return ['index' => ListGameBridgeOperations::route('/')];
    }
}
