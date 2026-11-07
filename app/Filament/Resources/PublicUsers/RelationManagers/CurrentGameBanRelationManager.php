<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\GameBanConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Support\GameBanIssuerLink;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\GameBan\GameAccountBanControl;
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
class CurrentGameBanRelationManager extends RelationManager
{
    protected static string $relationship = 'gameBanControls';

    protected static ?string $title = 'Current Game Ban';

    protected static bool $isLazy = false;

    /** Require both user inspection and private ban access; never expose this manager on edit pages. */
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

    /** Show the last confirmed local state, including external bans; no runtime game database access. */
    public function table(Table $table): Table
    {
        return $table->description('Last confirmed state. Expiry and removal require successful synchronization.')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->where(app(GameBanConfiguration::class)->scope())->with('imposition.admin'))
            ->columns([
                TextColumn::make('banned_at')->label('Banned at (UTC)')->placeholder('Unavailable')
                    ->formatStateUsing(fn (int $state): string => gmdate('Y-m-d H:i:s', $state)),
                TextColumn::make('expires_at')->label('Expires at (UTC)')->placeholder('Unavailable')
                    ->formatStateUsing(fn (int $state): string => $state === 0
                        ? 'Permanent' : gmdate('Y-m-d H:i:s', $state)),
                ReasonColumn::make('ban_reason')->label('Reason')->placeholder('Unavailable'),
                TextColumn::make('moderator_name')->label('Banned by')->wrap()->placeholder('Unavailable')
                    ->url(fn (GameAccountBanControl $record): ?string => $record->origin === 'laac'
                        ? GameBanIssuerLink::forOperation($record->imposition) : null),
                TextColumn::make('origin')->label('Source')->badge(),
                TextColumn::make('observed_at')->label('Last verified (UTC)')
                    ->dateTime('Y-m-d H:i:s')->timezone('UTC'),
            ])->recordUrl(null)->emptyStateHeading('No tracked game ban')->paginated([5, 10, 25]);
    }
}
