<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\Admin\ListAdminGuilds;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\ViewModels\GuildSettingsLabels;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameGuilds\Pages\EditGameGuild;
use App\Filament\Resources\GameGuilds\Pages\ListGameGuilds;
use App\Filament\Resources\GameGuilds\Pages\ViewGameGuild;
use App\Filament\Resources\GameGuilds\RelationManagers\MembershipsRelationManager;
use App\Filament\Resources\GameGuilds\RelationManagers\OperationsRelationManager;
use App\Filament\Resources\GameGuilds\RelationManagers\RanksRelationManager;
use App\Filament\Resources\GameGuilds\RelationManagers\RecruitmentRequestsRelationManager;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\GameGuild\GameGuild;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use UnitEnum;

/**
 * Filament schema composition references component types; all mutations delegate to permission-checked use cases.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class GameGuildResource extends Resource
{
    protected static ?string $model = GameGuild::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Guilds';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 32;

    /** @return Builder<GameGuild> */
    public static function getEloquentQuery(): Builder
    {
        return app(ListAdminGuilds::class)->query();
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('avatar_preview')->label('Avatar')->width(128)->height(128)
                ->state(fn (GameGuild $record): ?string => $record->avatar_path === null ? null
                    : route('admin.guild-images.show', ['image' => pathinfo($record->avatar_path, PATHINFO_FILENAME)])),
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('leader_name')->label('Leader')->placeholder('Character not synchronized')
                ->url(self::getLeaderAccountUrl(...)),
            TextColumn::make('members_total')->label('Members')->sortable(),
            TextColumn::make('recruitment_mode')->label('Recruitment')->badge()->formatStateUsing(
                fn (string $state): string => app(GuildSettingsLabels::class)->recruitmentMode($state),
            ),
            TextColumn::make('active_wars')->label('Active wars'),
            TextColumn::make('lifecycle_state')->label('Leadership / dissolution')->badge()->placeholder('—'),
            TextColumn::make('dissolution_due_at')->label('Dissolution due (UTC)')
                ->dateTime('Y-m-d H:i')->timezone('UTC')->placeholder('—'),
            TextColumn::make('leadership_attention')->label('Leadership needs attention')->badge()
                ->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No'),
            TextColumn::make('deleted_at')->label('Deleted (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextColumn::make('source_missing_at')->label('Source missing since')
                ->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextColumn::make('observed_at')->label('Last sync (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->filters([
            SelectFilter::make('recruitment_mode')->options(['open' => 'Open',
                'invitation_only' => 'Invitation only', 'closed' => 'Closed']),
            TernaryFilter::make('source_missing_at')->label('Missing from source')->nullable(),
            TernaryFilter::make('leadership_attention')->label('Leadership needs attention'),
            TernaryFilter::make('deleted_at')->label('Deleted')->nullable(),
        ])->recordActions([ViewAction::make(), EditAction::make()])
            ->defaultSort('name')->paginated([10, 25, 50]);
    }

    /** @throws InvalidArgumentException If configured guild description limits exceed storage-safe bounds. */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->disabled()->dehydrated(false),
            TextInput::make('short_description')->label(__('Short description'))
                ->maxLength(app(GuildConfiguration::class)->shortDescriptionMaximumLength())->columnSpanFull(),
            Textarea::make('description')->maxLength(app(GuildConfiguration::class)->descriptionMaximumLength())
                ->columnSpanFull(),
            Select::make('recruitment_mode')->options(['open' => 'Open', 'invitation_only' => 'Invitation only',
                'closed' => 'Closed'])->required(),
            Select::make('inviter_role')->options(['leader' => 'Leader', 'vice_leader' => 'Leader and Vice-Leader',
                'member' => 'All members'])->required(),
            TextInput::make('minimum_level')->numeric()->minValue(1)->maxValue(1000000)->required(),
            Toggle::make('premium_required'),
            Textarea::make('reason')->label('Audit reason')->required()->maxLength(1000)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([Section::make('Guild')->schema([
            TextEntry::make('name'), TextEntry::make('external_id')->label('TFS guild ID'),
            TextEntry::make('leader_name')->label('Leader')->url(self::getLeaderAccountUrl(...)),
            TextEntry::make('members_total')->label('Members'),
            TextEntry::make('short_description')->label(__('Short description'))->columnSpanFull(),
            TextEntry::make('description')->columnSpanFull(),
            TextEntry::make('recruitment_mode')->formatStateUsing(
                fn (string $state): string => app(GuildSettingsLabels::class)->recruitmentMode($state),
            ),
            TextEntry::make('inviter_role')->formatStateUsing(
                fn (string $state): string => app(GuildSettingsLabels::class)->invitationRole($state),
            ),
            TextEntry::make('minimum_level'), TextEntry::make('premium_required'),
            TextEntry::make('lifecycle_state')->label('Leadership / dissolution')->placeholder('—'),
            TextEntry::make('dissolution_due_at')->label('Dissolution due (UTC)')
                ->dateTime('Y-m-d H:i')->timezone('UTC')->placeholder('—'),
            TextEntry::make('leadership_attention')->label('Leadership needs attention')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No'),
            TextEntry::make('deleted_at')->label('Deleted (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextEntry::make('source_missing_at')->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextEntry::make('integration_notice')->state(fn (): string => config('game-guilds.write_backend') === 'bridge'
                ? 'Guild changes support online players through the v2 bridge and the engine refresh extension. '
                    .'Rank-definition edits remain unavailable. War management requires its runtime integration.'
                : 'Legacy v1 guild changes require offline targets; dissolution requires all members offline. '
                    .'Enable runtime integration only after installing its engine extension and bridge handlers.')
                ->columnSpanFull(),
        ])->columns(['sm' => 2])->columnSpanFull()]);
    }

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameGuildsView);
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return self::canViewAny() && $record->getAttribute('source_missing_at') === null
            && $record->getAttribute('deleted_at') === null
            && $record->getAttribute('name_hold_operation_id') === null
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameGuildsManage);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListGameGuilds::route('/'), 'view' => ViewGameGuild::route('/{record}'),
            'edit' => EditGameGuild::route('/{record}/edit')];
    }

    public static function getRelations(): array
    {
        return [MembershipsRelationManager::class, RanksRelationManager::class,
            RecruitmentRequestsRelationManager::class, OperationsRelationManager::class];
    }

    /** Link the leader to their LAAC account when the administrator can open it. */
    private static function getLeaderAccountUrl(GameGuild $record): ?string
    {
        return $record->leader_user_id !== null && PublicUserResource::canAccess()
            ? PublicUserResource::getUrl('view', ['record' => $record->leader_user_id])
            : null;
    }
}
