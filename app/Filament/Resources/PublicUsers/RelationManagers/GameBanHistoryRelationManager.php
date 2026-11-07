<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\GameBanConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBan\GameBanAction;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Support\GameBanIssuerLink;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\GameBan\GameAccountBanOperation;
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

    protected static ?string $title = 'Ban History (LAAC)';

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
            'Confirmed LAAC bans with their original expiry. External bans are shown in Current Game Ban; '
            .'their historical records are not imported. Shortening and lifting remain in the operation journal.',
        )->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->where(app(GameBanConfiguration::class)->scope())
            ->where('action', GameBanAction::Impose)->where('state', 'completed')->with('admin'))
            ->defaultSort('created_at', 'desc')->columns([
                TextColumn::make('created_at')->label('Recorded at (UTC)')
                    ->dateTime('Y-m-d H:i:s')->timezone('UTC')->sortable(),
                TextColumn::make('after_expires_at')->label('Original expiry (UTC)')->placeholder('Unavailable')
                    ->formatStateUsing(fn (int $state): string => $state === 0
                        ? 'Permanent' : gmdate('Y-m-d H:i:s', $state)),
                ReasonColumn::make('change_reason')->label('Ban reason'),
                TextColumn::make('issuer_name')->label('Banned by')->wrap()->placeholder('Unavailable')
                    ->state(function (GameAccountBanOperation $record): ?string {
                        return $record->admin_display_name ?? $record->admin?->nickname;
                    })
                    ->url(fn (GameAccountBanOperation $record): ?string => GameBanIssuerLink::forOperation($record)),
            ])->recordUrl(null)->emptyStateHeading('No confirmed LAAC bans')->paginated([5, 10, 25, 50])
            ->defaultPaginationPageOption(5);
    }
}
