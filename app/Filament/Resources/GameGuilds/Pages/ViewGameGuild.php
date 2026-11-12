<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GameGuilds\GuildLifecycleActions;
use App\Models\GameGuild\GameGuild;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

final class ViewGameGuild extends ViewRecord
{
    protected static string $resource = GameGuildResource::class;

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    protected function getHeaderActions(): array
    {
        return [...array_filter(GuildLifecycleActions::make(),
            fn (Action $action): bool => $action->getName() !== 'transferLeadership'), EditAction::make(),
            Action::make('refreshGuildRuntime')->label('Refresh in TFS')->icon('heroicon-o-arrow-path')
                ->visible(fn (GameGuild $record): bool => GameGuildResource::canEdit($record)
                    && app(AdminPermissionChecker::class)->currentAdminUser()?->isSuperAdmin())
                ->modalHeading('Refresh guild in TFS')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalContent(fn (GameGuild $record) => view('filament.guild-runtime-refresh',
                    ['guildId' => $record->id])),
        ];
    }
}
