<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuildWars\RelationManagers;

use App\Application\GameGuild\War\GuildWarQueries;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GameGuildWarKill;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class KillsRelationManager extends RelationManager
{
    protected static string $relationship = 'kills';

    protected static ?string $title = 'Recorded war kills';

    /**
     * Historical player names remain event text; guild names come from the owning war's recorded participants.
     *
     * @throws QueryException If participant or administrator permission data cannot be read.
     */
    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(
            fn (Builder $query) => app(GuildWarQueries::class)->withCharacterOwners($query),
        )->columns([
            TextColumn::make('data.killer')->label('Killer')
                ->url(fn (GameGuildWarKill $record): ?string => self::ownerUrl($record->killer_public_user_id)),
            TextColumn::make('data.target')->label('Victim')
                ->url(fn (GameGuildWarKill $record): ?string => self::ownerUrl($record->target_public_user_id)),
            ...$this->guildColumns(),
            TextColumn::make('occurred_at')->label('Occurred (UTC)')
                ->formatStateUsing(fn ($state): string => gmdate('Y-m-d H:i', (int) $state)),
        ])->defaultSort('occurred_at', 'desc')->paginated([10, 25, 50]);
    }

    /** Link only resolved owners and respect the separate public-user viewing permission. */
    private static function ownerUrl(?int $userId): ?string
    {
        return $userId !== null && PublicUserResource::canAccess()
            ? PublicUserResource::getUrl('view', ['record' => $userId]) : null;
    }

    /**
     * Resolve two guilds once per table, never once per kill; reused/missing identities keep plain historical names.
     *
     * @return list<TextColumn>
     *
     * @throws QueryException If the current participant projection or permissions cannot be read.
     */
    private function guildColumns(): array
    {
        $war = $this->getOwnerRecord();
        assert($war instanceof GameGuildWar);
        $guilds = app(GuildWarQueries::class)->participants($war)->keyBy('external_id');
        $names = [$war->guild_one_id => $war->data['name1'], $war->guild_two_id => $war->data['name2']];
        $urls = $guilds->map(fn (GameGuild $guild): ?string => GameGuildResource::canView($guild)
            ? GameGuildResource::getUrl('view', ['record' => $guild]) : null);

        return array_map(fn (string $field, string $label): TextColumn => TextColumn::make($field)->label($label)
            ->formatStateUsing(fn (GameGuildWarKill $record): string => $names[$record->{$field}] ?? 'Unknown guild')
            ->url(fn (GameGuildWarKill $record): ?string => $urls->get($record->{$field})),
            ['guild_id', 'target_guild_id'], ['Killer guild', 'Victim guild']);
    }
}
