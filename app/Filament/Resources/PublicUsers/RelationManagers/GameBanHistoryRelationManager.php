<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\ListGameBanHistory;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Support\GameBanIssuerLink;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\GameBan\GameBanHistoryEntry;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class GameBanHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'gameBanOperations';

    protected static ?string $title = 'Ban History';

    protected static bool $isLazy = false;

    /** Keep private reasons behind both user-view and ban-view permissions. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $permissions = app(AdminPermissionChecker::class);

        return $ownerRecord instanceof User && is_a($pageClass, ViewPublicUser::class, true)
            && $permissions->currentCan(AdminPermissionKey::PublicUsersView)
            && $permissions->currentCan(AdminPermissionKey::GameBansView);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    /** List confirmed impositions only, not failed attempts or later change reasons masquerading as new bans. */
    public function table(Table $table): Table
    {
        return $table->description(
            'Confirmed LAAC bans and imported TFS history. Original expiry and actual end are distinct; '
            .'changes remain in the operation journal.',
        )->relationship(null)->query(fn () => app(ListGameBanHistory::class)
            ->forUser($this->getOwnerRecord()->getKey()))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('created_at')->label('Recorded at (UTC)')
                    ->dateTime('Y-m-d H:i:s')->timezone('UTC')->sortable(),
                TextColumn::make('banned_at')->label('Banned at (UTC)')->placeholder('Unavailable')
                    ->formatStateUsing(fn (int $state): string => gmdate('Y-m-d H:i:s', $state)),
                TextColumn::make('after_expires_at')->label('Original expiry (UTC)')->placeholder('Unavailable')
                    ->formatStateUsing(fn (int $state): string => $state === 0
                        ? 'Permanent' : gmdate('Y-m-d H:i:s', $state)),
                ReasonColumn::make('change_reason')->label('Ban reason'),
                TextColumn::make('issuer_name')->label('Banned by')->wrap()->placeholder('Unavailable')
                    ->state(function (GameBanHistoryEntry $record): ?string {
                        return $record->admin_display_name ?? $record->operation?->admin?->nickname;
                    })
                    ->url(function (GameBanHistoryEntry $record): ?string {
                        return GameBanIssuerLink::forOperation($record->operation);
                    }),
                TextColumn::make('ended_at')->label('Ended at (UTC)')->placeholder('Unavailable')
                    ->formatStateUsing(fn (int $state): string => gmdate('Y-m-d H:i:s', $state)),
                TextColumn::make('source')->label('Source')->badge(),
            ])->recordUrl(null)->emptyStateHeading('No confirmed bans')->paginated([5, 10, 25, 50])
            ->defaultPaginationPageOption(5);
    }
}
