<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuildWars;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildWarQueries;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameGuildWars\Pages\ListGameGuildWars;
use App\Filament\Resources\GameGuildWars\Pages\ViewGameGuildWar;
use App\Filament\Resources\GameGuildWars\RelationManagers\KillsRelationManager;
use App\Models\GameGuild\GameGuildWar;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
            TextColumn::make('data.name1')->label('Guild one'), TextColumn::make('data.name2')->label('Guild two'),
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
            TextEntry::make('data.name1')->label('Guild one'), TextEntry::make('data.name2')->label('Guild two'),
            TextEntry::make('state'), TextEntry::make('scoring_policy'),
            TextEntry::make('calculated_score')->label('Recorded score')->state(function (
                GameGuildWar $record,
            ): string {
                $score = app(GuildWarQueries::class)->score($record);

                return $score['outcome'] === 'unverified' ? 'Unavailable' : $score['one'].' : '.$score['two'];
            }),
            TextEntry::make('data.started')->label('Started (UTC)')->formatStateUsing(
                fn ($state): string => (int) $state > 0 ? gmdate('Y-m-d H:i', (int) $state) : 'Unavailable'),
            TextEntry::make('data.ended')->label('Ended (UTC)')->formatStateUsing(
                fn ($state): string => (int) $state > 0 ? gmdate('Y-m-d H:i', (int) $state) : 'Not ended'),
            TextEntry::make('notice')->state('Scores represent the available recorded history. '
                .'No official winner or complete lifetime history is inferred. Source writes are blocked.'),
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
}
