<?php

declare(strict_types=1);

namespace App\Filament\Resources\GuildWarAgreements;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\ViewModels\GuildWarLabels;
use App\Application\GameGuild\War\AdminManageGuildWar;
use App\Application\GameGuild\War\ReadGuildWarAgreements;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Filament\Resources\GuildWarAgreements\Pages\ListGuildWarAgreements;
use App\Filament\Resources\GuildWarAgreements\Pages\ViewGuildWarAgreement;
use App\Filament\Resources\GuildWarAgreements\RelationManagers\EventsRelationManager;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GuildWarAgreement;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class GuildWarAgreementResource extends Resource
{
    protected static ?string $model = GuildWarAgreement::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Guild War Agreements';

    protected static ?int $navigationSort = 34;

    /** @return Builder<GuildWarAgreement> */
    public static function getEloquentQuery(): Builder
    {
        return app(ReadGuildWarAgreements::class)->query()->withTrashed()->with(['guildOne', 'guildTwo']);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->sortable(),
            ...GuildWarGuildColumns::participants(),
            TextColumn::make('mode')->badge()->formatStateUsing(
                fn (string $state): string => app(GuildWarLabels::class)->mode($state),
            ),
            TextColumn::make('state')->badge()->formatStateUsing(
                fn (string $state): string => app(GuildWarLabels::class)->state($state),
            ),
            TextColumn::make('terms.frag_limit')->label('Frag limit'),
            TextColumn::make('terms.duration_days')->label('Days'),
            TextColumn::make('started_at')->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextColumn::make('outcome'), TextColumn::make('end_reason')->formatStateUsing(
                fn (string $state): string => app(GuildWarLabels::class)->endReason($state),
            ),
        ])->filters([SelectFilter::make('state')->options(array_combine(
            ['proposed', 'scheduled', 'start_pending', 'active', 'end_pending', 'ended', 'expired', 'invalidated'],
            ['Proposed', 'Scheduled', 'Awaiting start', 'Active', 'Awaiting end', 'Ended', 'Expired', 'Invalidated'],
        )), TrashedFilter::make()])->recordActions([ViewAction::make(), self::endAction(), self::removeAction()])
            ->defaultSort('id', 'desc')
            ->paginated([10, 25, 50]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Agreement')->schema([
                TextEntry::make('identities.one.name')->label('Aggressor'),
                TextEntry::make('identities.two.name')->label('Defender'),
                TextEntry::make('state')->badge()->formatStateUsing(
                    fn (string $state): string => app(GuildWarLabels::class)->state($state),
                ),
                TextEntry::make('mode')->badge()->formatStateUsing(
                    fn (string $state): string => app(GuildWarLabels::class)->mode($state),
                ),
            ])->columns(['sm' => 2])->columnSpanFull(),
            Section::make('Agreed conditions')->description('Frozen at declaration; not current server defaults.')
                ->schema([
                    TextEntry::make('terms.frag_limit')->label('Frag limit'),
                    TextEntry::make('terms.duration_days')->label('Duration (days)'),
                    TextEntry::make('terms.surrender_after_days')->label('Surrender after (days)'),
                    TextEntry::make('terms.surrender_sides')->label('Who may surrender')
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'both' => 'Both sides', 'aggressor' => 'Aggressor', 'defender' => 'Defender',
                            default => $state,
                        }),
                    TextEntry::make('terms.notice_minutes')->label('Unilateral notice (minutes)'),
                    TextEntry::make('terms.proposal_ttl_hours')->label('Proposal lifetime (hours)'),
                    TextEntry::make('terms.peace_ttl_hours')->label('Peace proposal lifetime (hours)'),
                    TextEntry::make('terms.scoring_policy')->label('Scoring policy'),
                ])->columns(['sm' => 2, 'xl' => 3])->columnSpanFull(),
            Section::make('Schedule')->description('Scheduled end uses the confirmed start when available. '
                .'Frag limits or another confirmed ending may end the war earlier.')->schema([
                    self::dateEntry('scheduled_at', 'Scheduled start (UTC)'),
                    self::dateEntry('scheduled_end', 'Scheduled end (UTC)')
                        ->getStateUsing(
                            fn (GuildWarAgreement $record) => app(ReadGuildWarAgreements::class)->scheduledEnd($record),
                        ),
                    self::dateEntry('started_at', 'Started at (UTC)'),
                    self::dateEntry('ended_at', 'Ended at (UTC)'),
                    self::dateEntry('expires_at', 'Proposal expires at (UTC)'),
                    self::dateEntry('peace_expires_at', 'Peace proposal expires at (UTC)'),
                ])->columns(['sm' => 2, 'xl' => 3])->columnSpanFull(),
            Section::make('Result and integration')->schema([
                TextEntry::make('outcome')->placeholder('—'),
                TextEntry::make('end_reason')->placeholder('—')->formatStateUsing(
                    fn (string $state): string => app(GuildWarLabels::class)->endReason($state),
                ),
                TextEntry::make('final_score.one')->label('Aggressor kills')->placeholder('—'),
                TextEntry::make('final_score.two')->label('Defender kills')->placeholder('—'),
                TextEntry::make('external_war_id')->label('TFS war ID')->placeholder('—'),
                TextEntry::make('bridge_operation_id')->label('Bridge command ID')->copyable()->placeholder('—'),
            ])->columns(['sm' => 2, 'xl' => 3])->columnSpanFull(),
        ]);
    }

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameGuildWarsView);
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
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
        return ['index' => ListGuildWarAgreements::route('/'), 'view' => ViewGuildWarAgreement::route('/{record}')];
    }

    public static function getRelations(): array
    {
        return [EventsRelationManager::class];
    }

    /** Confirmation and a dedicated permission cannot be bypassed by submitting a forged Filament action. */
    public static function endAction(): Action
    {
        return Action::make('endWar')->label('End war')->requiresConfirmation()
            ->visible(function (Model $record): bool {
                $agreement = self::manageableAgreement($record);

                return $agreement !== null && ! $agreement->trashed() && $agreement->state === 'active'
                    && $agreement->bridge_operation_id === null
                    && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameGuildWarsManage);
            })
            ->modalDescription('Ending requires confirmation from TFS. '
                .'Unresolved declares no winner; it is not a draw.')
            ->schema(self::decisionFields())
            ->action(function (Model $record, array $data): void {
                $agreement = self::manageableAgreement($record);
                if ($agreement === null) {
                    throw new ModelNotFoundException('The linked war agreement is unavailable.');
                }
                self::decide($agreement, $data, 'end');
            });
    }

    /** Preserve audit history and never hide an active war before its source-confirmed termination. */
    public static function removeAction(): Action
    {
        return Action::make('removeAgreement')->label('Delete')->color('danger')->requiresConfirmation()
            ->visible(fn (GuildWarAgreement $record) => ! $record->trashed()
                && $record->bridge_operation_id === null
                && ! in_array($record->state, ['start_pending', 'end_pending'], true)
                && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameGuildWarsManage))
            ->modalDescription('Unstarted agreements are removed immediately. Active wars end in TFS first. '
                .'Audit history is retained; the selected outcome applies only to active wars.')
            ->schema(self::decisionFields())
            ->action(fn (GuildWarAgreement $record, array $data) => self::decide($record, $data, 'remove'));
    }

    /**
     * Reuse the agreement workflow on source-war views without allowing writes to unrelated observations.
     *
     * @throws QueryException If the source agreement cannot be resolved.
     */
    private static function manageableAgreement(Model $record): ?GuildWarAgreement
    {
        if ($record instanceof GuildWarAgreement) {
            return $record;
        }
        if ($record instanceof GameGuildWar && $record->state === 'active') {
            return app(ReadGuildWarAgreements::class)->forSource($record);
        }

        return null;
    }

    /** Keep all timestamps explicitly UTC, with empty dates distinguishable from a confirmed event. */
    private static function dateEntry(string $field, string $label): TextEntry
    {
        return TextEntry::make($field)->label($label)->dateTime('Y-m-d H:i:s')->timezone('UTC')->placeholder('—');
    }

    /** @return array<Select|Textarea> */
    private static function decisionFields(): array
    {
        return [Select::make('outcome')->required()->default('unresolved')->options([
            'unresolved' => 'Unresolved (no winner)', 'draw' => 'Draw',
            'one' => 'Aggressor wins', 'two' => 'Defender wins']),
            Textarea::make('reason')->required()->minLength(3)->maxLength(1000)];
    }

    /**
     * Delegate authorization and transactions to the application action; report business-state races in the modal.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException If the administrator lacks current permission.
     * @throws ValidationException If decision data is invalid.
     * @throws HttpException If the admin session is missing.
     * @throws ModelNotFoundException If the agreement disappeared.
     * @throws QueryException If intent or audit persistence fails.
     * @throws JsonEncodingException If intent or audit data cannot be encoded.
     * @throws PDOException If transaction setup/commit fails.
     * @throws Throwable If model/transaction or notification extensions fail.
     */
    private static function decide(GuildWarAgreement $record, array $data, string $operation): void
    {
        $actor = app(AdminPermissionChecker::class)->currentAdminUser();
        abort_unless($actor instanceof AdminUser, 403);
        try {
            app(AdminManageGuildWar::class)->{$operation}($actor, $record->id, $data['outcome'], $data['reason']);
            Notification::make()->success()->title($record->state === 'active'
                ? 'War termination requested; awaiting TFS confirmation.' : 'Agreement removed.')->send();
        } catch (GuildActionRejectedException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        }
    }
}
