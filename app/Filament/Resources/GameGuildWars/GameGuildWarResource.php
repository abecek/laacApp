<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuildWars;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\War\GuildWarQueries;
use App\Application\GameGuild\War\ReadGuildWarAgreements;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GameGuildWars\Pages\ListGameGuildWars;
use App\Filament\Resources\GameGuildWars\Pages\ViewGameGuildWar;
use App\Filament\Resources\GameGuildWars\RelationManagers\KillsRelationManager;
use App\Filament\Resources\GuildWarAgreements\GuildWarAgreementResource;
use App\Models\GameGuild\GameGuildWar;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class GameGuildWarResource extends Resource
{
    protected static ?string $model = GameGuildWar::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Guild Wars';

    protected static ?int $navigationSort = 33;

    /** @return Builder<GameGuildWar> */
    public static function getEloquentQuery(): Builder
    {
        return GameGuildWar::query()->where(app(GuildConfiguration::class)->scope());
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('external_id')->label('TFS war ID')->searchable(),
            TextColumn::make('data.name1')->label('Aggressor'), TextColumn::make('data.name2')->label('Defender'),
            TextColumn::make('state')->badge(), TextColumn::make('scoring_policy')->label('Scoring policy'),
            TextColumn::make('observed_at')->label('Observed (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextColumn::make('source_missing_at')->label('Source missing (UTC)')
                ->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->filters([SelectFilter::make('state')->options(['active' => 'Active', 'ended' => 'Ended',
            'pending' => 'Pending', 'unknown' => 'Unknown'])])->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc')->paginated([10, 25, 50]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('data.name1')->label('Aggressor')
                ->url(fn (GameGuildWar $record): ?string => self::participantUrl($record, 'one')),
            TextEntry::make('data.name2')->label('Defender')
                ->url(fn (GameGuildWar $record): ?string => self::participantUrl($record, 'two')),
            TextEntry::make('state'), TextEntry::make('scoring_policy'),
            TextEntry::make('calculated_score')->label('Recorded score')->state(function (
                GameGuildWar $record,
            ): string {
                $score = app(GuildWarQueries::class)->score($record);

                return $score['outcome'] === 'unverified' ? 'Unavailable' : $score['one'].' : '.$score['two'];
            }),
            TextEntry::make('data.started')->label('Started (UTC)')->formatStateUsing(
                fn ($state): string => (int) $state > 0 ? gmdate('Y-m-d H:i:s', (int) $state) : 'Unavailable'),
            TextEntry::make('data.ended')->label('Ended (UTC)')->formatStateUsing(
                fn ($state): string => (int) $state > 0 ? gmdate('Y-m-d H:i:s', (int) $state) : 'Not ended'),
            TextEntry::make('notice')->state('Scores represent the available recorded history. '
                .'No complete lifetime history is inferred. Ending a managed war requires its matching LAAC '
                .'agreement, management permission and confirmation from TFS.'),
            self::warConditions(),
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
        return ['index' => ListGameGuildWars::route('/'), 'view' => ViewGameGuildWar::route('/{record}')];
    }

    public static function getRelations(): array
    {
        return [KillsRelationManager::class];
    }

    /**
     * Keep historical names while linking only a surviving guild incarnation visible to the current admin.
     *
     * @throws QueryException If the participant projection or permissions cannot be read.
     */
    private static function participantUrl(GameGuildWar $record, string $side): ?string
    {
        $guild = app(GuildWarQueries::class)->participants($record)
            ->firstWhere('external_id', $record->{'guild_'.$side.'_id'});

        return $guild !== null && GameGuildResource::canView($guild)
            ? GameGuildResource::getUrl('view', ['record' => $guild]) : null;
    }

    /**
     * Show agreed rules once per section; unknown imported conditions must not fall back to current defaults.
     *
     * @throws QueryException If the matching agreement cannot be read when its section is rendered.
     */
    private static function warConditions(): Section
    {
        return Section::make('War conditions')->schema(function (GameGuildWar $record): array {
            $reader = app(ReadGuildWarAgreements::class);
            $agreement = $reader->historyForSource($record);
            if ($agreement === null) {
                return [TextEntry::make('conditions_unavailable')
                    ->state('No matching LAAC agreement; original war conditions are unavailable.')];
            }

            return [
                TextEntry::make('agreement_reference')->label('War agreement')->state($agreement->id)
                    ->url(GuildWarAgreementResource::getUrl('view', ['record' => $agreement])),
                TextEntry::make('agreement_mode')->label('Mode')->state($agreement->mode),
                TextEntry::make('frag_limit')->label('Frag limit')->state($agreement->terms['frag_limit']),
                TextEntry::make('duration_days')->label('Duration (days)')->state($agreement->terms['duration_days']),
                TextEntry::make('surrender_after_days')->label('Surrender after (days)')
                    ->state($agreement->terms['surrender_after_days']),
                TextEntry::make('surrender_sides')->label('Who may surrender')
                    ->state(ucfirst($agreement->terms['surrender_sides'])),
                TextEntry::make('notice_minutes')->label('Unilateral notice (minutes)')
                    ->state($agreement->terms['notice_minutes']),
                TextEntry::make('scheduled_start')->label('Scheduled start (UTC)')->state($agreement->scheduled_at)
                    ->dateTime('Y-m-d H:i:s')->timezone('UTC')->placeholder('—'),
                TextEntry::make('scheduled_end')->label('Scheduled end (UTC)')->state($reader->scheduledEnd($agreement))
                    ->dateTime('Y-m-d H:i:s')->timezone('UTC')->placeholder('—')
                    ->helperText('Based on the confirmed start. Frag limits or another ending may finish it earlier.'),
            ];
        })->columns(['sm' => 2, 'xl' => 3])->columnSpanFull();
    }
}
