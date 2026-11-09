<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\Pages;

use App\Filament\Resources\GameGuilds\GameGuildResource;
use Filament\Resources\Pages\ListRecords;

final class ListGameGuilds extends ListRecords
{
    protected static string $resource = GameGuildResource::class;
}
