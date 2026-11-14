<?php

declare(strict_types=1);

namespace App\Filament\Resources\GuildOperations;

use App\Filament\Resources\AdminUsers\AdminUserResource;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildWarEvent;
use Filament\Tables\Columns\TextColumn;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class GuildOperationColumns
{
    /** Link only existing actors that the current moderator is permitted to inspect.
     * @return list<TextColumn>
     */
    public static function actors(): array
    {
        return [TextColumn::make('user.nickname')->label('Public User')->placeholder('—')->searchable()
            ->url(fn (GuildOperation|GuildWarEvent $record): ?string => $record->user !== null
                && PublicUserResource::canView($record->user)
                ? PublicUserResource::getUrl('view', ['record' => $record->user]) : null),
            TextColumn::make('admin.nickname')->label('Admin')->placeholder('—')->searchable()
                ->url(fn (GuildOperation|GuildWarEvent $record): ?string => $record->admin !== null
                    && AdminUserResource::canView($record->admin)
                    ? AdminUserResource::getUrl('view', ['record' => $record->admin]) : null),
        ];
    }
}
