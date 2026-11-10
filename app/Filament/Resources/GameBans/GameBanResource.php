<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameBans;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\ListGameAccountBans;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameBans\Pages\ListGameBans;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Support\GameBanIssuerLink;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\GameBan\GameAccountBan;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Read-only engine snapshot; portal-wide ban changes use the linked public user's dedicated actions.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class GameBanResource extends Resource
{
    protected static ?string $model = GameAccountBan::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Game Bans';

    protected static ?int $navigationSort = 30;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('banned_at', 'desc')->columns([
            TextColumn::make('external_account_id')->label('TFS account ID')->searchable(),
            TextColumn::make('portal_nickname')->label('Public User')->placeholder('No active link')
                ->url(fn (GameAccountBan $record): ?string => $record->portal_user_id !== null
                    && PublicUserResource::canAccess()
                    ? PublicUserResource::getUrl('view', ['record' => $record->portal_user_id]) : null),
            ReasonColumn::make('reason')->searchable(),
            TextColumn::make('issuer_name')->label('Banned by')->placeholder('Unavailable')->wrap()
                ->state(function (GameAccountBan $record): ?string {
                    return $record->laac_moderator_name ?? $record->moderator_name;
                })
                ->url(fn (GameAccountBan $record): ?string => GameBanIssuerLink::forOperation($record->laacImposition)),
            TextColumn::make('banned_at')->label('Banned at (UTC)')
                ->formatStateUsing(fn (int $state): string => gmdate('Y-m-d H:i:s', $state))->sortable(),
            TextColumn::make('expires_at')->label('Expires at (UTC)')
                ->formatStateUsing(fn (int $state): string => $state === 0
                    ? 'Permanent' : gmdate('Y-m-d H:i:s', $state))
                ->sortable(),
            TextColumn::make('observed_at')->label('Last source check (UTC)')
                ->dateTime('Y-m-d H:i:s')->timezone('UTC')->sortable(),
        ])->recordUrl(null)->paginated([25, 50, 100]);
    }

    /** @return Builder<GameAccountBan> */
    public static function getEloquentQuery(): Builder
    {
        return app(ListGameAccountBans::class)->query();
    }

    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameBansView);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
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

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ListGameBans::route('/')];
    }
}
