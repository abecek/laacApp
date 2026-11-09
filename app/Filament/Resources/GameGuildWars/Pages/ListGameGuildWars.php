<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuildWars\Pages;

use App\Filament\Resources\GameGuildWars\GameGuildWarResource;
use Filament\Resources\Pages\ListRecords;

final class ListGameGuildWars extends ListRecords
{
    protected static string $resource = GameGuildWarResource::class;
}
