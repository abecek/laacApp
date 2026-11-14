<?php

declare(strict_types=1);

namespace App\Filament\Resources\GuildWarAgreements;

use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Models\GameGuild\GuildWarAgreement;
use App\Models\GameGuild\GuildWarEvent;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\QueryException;

/** @SuppressWarnings("PHPMD.StaticAccess") Filament column and route factories. */
final class GuildWarGuildColumns
{
    /** Show immutable participant names with permission-aware links to the same surviving source incarnation.
     * @return list<TextColumn>
     */
    public static function participants(): array
    {
        return [self::participant('one', 'Aggressor'), self::participant('two', 'Defender')];
    }

    /** Shared columns keep the agreement listing and its operation journal consistent. */
    private static function participant(string $side, string $label): TextColumn
    {
        return TextColumn::make('identities.'.$side.'.name')->label($label)->placeholder('—')
            ->getStateUsing(fn (GuildWarAgreement|GuildWarEvent $record): ?string => self::name($record, $side))
            ->url(fn (GuildWarAgreement|GuildWarEvent $record): ?string => self::url(self::agreement($record), $side));
    }

    /** Preserve recorded participant names even when the referenced guild no longer exists. */
    private static function name(GuildWarAgreement|GuildWarEvent $record, string $side): ?string
    {
        return self::agreement($record)?->identities[$side]['name']
            ?? data_get($record, 'data.identities.'.$side.'.name');
    }

    /** Read the eagerly loaded context; archived agreements remain valid historical references. */
    private static function agreement(GuildWarAgreement|GuildWarEvent $record): ?GuildWarAgreement
    {
        return $record instanceof GuildWarAgreement ? $record : $record->agreement;
    }

    /**
     * Missing records, reused identities and unavailable permissions must never produce misleading links.
     *
     * @throws QueryException If guild or administrator permission data cannot be read.
     */
    private static function url(?GuildWarAgreement $agreement, string $side): ?string
    {
        if ($agreement === null) {
            return null;
        }
        $guild = $side === 'one' ? $agreement->guildOne : $agreement->guildTwo;
        $identity = $agreement->identities[$side];
        if ($guild === null || $guild->external_id !== $identity['id']
            || (string) $guild->source_created_at !== $identity['created']
            || $guild->only(['server_key', 'driver_key', 'driver_profile']) !==
                $agreement->only(['server_key', 'driver_key', 'driver_profile'])
            || ! GameGuildResource::canView($guild)) {
            return null;
        }

        return GameGuildResource::getUrl('view', ['record' => $guild]);
    }
}
