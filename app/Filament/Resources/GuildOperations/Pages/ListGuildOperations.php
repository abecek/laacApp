<?php

declare(strict_types=1);

namespace App\Filament\Resources\GuildOperations\Pages;

use App\Filament\Resources\GuildOperations\GuildOperationResource;
use Filament\Resources\Pages\ListRecords;

final class ListGuildOperations extends ListRecords
{
    protected static string $resource = GuildOperationResource::class;
}
