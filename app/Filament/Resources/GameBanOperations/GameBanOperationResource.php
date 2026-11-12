<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameBanOperations;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\GameBanConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBan\GameBanAction;
use App\Filament\Resources\AdminUsers\AdminUserResource;
use App\Filament\Resources\GameBanOperations\Pages\ListGameBanOperations;
use App\Filament\Resources\GameBridgeOperations\GameBridgeOperationResource;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * An immutable operator audit trail, including writes whose outcome could not be confirmed.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class GameBanOperationResource extends Resource
{
    protected static ?string $model = GameAccountBanOperation::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Game Ban Operations';

    protected static ?int $navigationSort = 31;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('id')->sortable(),
            TextColumn::make('external_account_id')->label('TFS account ID')->searchable()
                ->url(fn (GameAccountBanOperation $record): ?string => self::linkedUserUrl($record)),
            TextColumn::make('user.nickname')->label('Public User')->placeholder('—')->searchable()
                ->url(fn (GameAccountBanOperation $record): ?string => self::userUrl($record->user)),
            TextColumn::make('admin_user_id')->label('Admin ID')
                ->url(fn (GameAccountBanOperation $record): ?string => $record->admin !== null
                    && AdminUserResource::canView($record->admin)
                    ? AdminUserResource::getUrl('view', ['record' => $record->admin]) : null),
            TextColumn::make('action')->badge(),
            TextColumn::make('state')->badge()->color(fn (string $state): string => match ($state) {
                'completed' => 'success', 'pending', 'review' => 'warning', default => 'danger',
            }),
            TextColumn::make('enforcement_state')->label('Game enforcement')->badge()->placeholder('Direct mode'),
            TextColumn::make('bridge_operation_id')->label('Bridge command')->copyable()->limit(12)
                ->url(fn (GameAccountBanOperation $record): ?string => $record->bridge_operation_id !== null
                    && GameBridgeOperationResource::canViewAny()
                    ? GameBridgeOperationResource::getUrl('index',
                        ['tableSearch' => $record->bridge_operation_id]) : null),
            ReasonColumn::make('change_reason'),
            TextColumn::make('before_expires_at')->label('Previous expiry (UTC)')->placeholder('None')
                ->formatStateUsing(fn (int $state): string => $state === 0
                    ? 'Permanent' : gmdate('Y-m-d H:i:s', $state)),
            TextColumn::make('after_expires_at')->label('Requested expiry (UTC)')->placeholder('Lifted')
                ->formatStateUsing(fn (int $state): string => $state === 0
                    ? 'Permanent' : gmdate('Y-m-d H:i:s', $state)),
            TextColumn::make('created_at')->label('Created at (UTC)')
                ->dateTime('Y-m-d H:i:s')->timezone('UTC')->sortable(),
            TextColumn::make('updated_at')->label('Updated at (UTC)')
                ->dateTime('Y-m-d H:i:s')->timezone('UTC')->sortable(),
        ])->filters([
            self::identifierFilter('external_account_id', 'TFS account ID'),
            self::identifierFilter('user_id', 'Public User ID'),
            self::identifierFilter('admin_user_id', 'Admin ID'),
            SelectFilter::make('action')->options([
                GameBanAction::Impose->value => 'Impose', GameBanAction::Shorten->value => 'Shorten',
                GameBanAction::Lift->value => 'Lift',
            ]),
            SelectFilter::make('state')->options([
                'pending' => 'Pending verification', 'review' => 'Operator review required',
                'completed' => 'Completed', 'failed' => 'Rejected',
            ]),
        ])->recordUrl(null)->paginated([25, 50, 100]);
    }

    /** @return Builder<GameAccountBanOperation> */
    public static function getEloquentQuery(): Builder
    {
        return GameAccountBanOperation::query()->where(app(GameBanConfiguration::class)->scope())
            ->with(['user', 'admin', 'gameAccountLink']);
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
        return ['index' => ListGameBanOperations::route('/')];
    }

    /** Exact bound comparisons avoid loading entire user lists and never interpret input as SQL. */
    private static function identifierFilter(string $column, string $label): Filter
    {
        return Filter::make($column)->label($label)->schema([
            TextInput::make('value')->label($label)->maxLength(128),
        ])->query(function (Builder $query, array $data) use ($column): Builder {
            $value = trim((string) ($data['value'] ?? ''));
            if ($value === '') {
                return $query;
            }
            // Reject malformed numeric IDs instead of allowing MariaDB's implicit string-to-number coercion.
            if (strlen($value) > 128 || ($column !== 'external_account_id'
                && preg_match('/^[1-9][0-9]{0,19}$/D', $value) !== 1)) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where($column, $value);
        })->indicateUsing(fn (array $data): ?string => filled($data['value'] ?? null)
            ? $label.': '.(string) $data['value'] : null);
    }

    /** Link only the original, still-active source association rather than guessing from a reused TFS ID. */
    private static function linkedUserUrl(GameAccountBanOperation $record): ?string
    {
        $link = $record->gameAccountLink;
        if ($link === null || $link->status !== GameAccountLinkStatus::Active
            || $link->external_account_id !== $record->external_account_id || $link->user_id !== $record->user_id
            || [$link->server_key, $link->driver_key, $link->driver_profile]
                !== [$record->server_key, $record->driver_key, $record->driver_profile]) {
            return null;
        }

        return self::userUrl($record->user);
    }

    /** Historical IDs remain readable when the target was deleted or its detail view is not authorized. */
    private static function userUrl(?User $user): ?string
    {
        return $user !== null && PublicUserResource::canView($user)
            ? PublicUserResource::getUrl('view', ['record' => $user]) : null;
    }
}
