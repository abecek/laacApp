<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\RequestGuildRename;
use App\Application\GameGuild\RequireGuildRename;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GameGuilds\GuildLifecycleActions;
use App\Models\GameGuild\GameGuild;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

final class ViewGameGuild extends ViewRecord
{
    protected static string $resource = GameGuildResource::class;

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    protected function getHeaderActions(): array
    {
        return [...array_filter(GuildLifecycleActions::make(),
            fn (Action $action): bool => $action->getName() !== 'transferLeadership'), EditAction::make(),
            $this->getNameHoldAction(),
            Action::make('refreshGuildRuntime')->label('Refresh in TFS')->icon('heroicon-o-arrow-path')
                ->visible(fn (GameGuild $record): bool => GameGuildResource::canEdit($record)
                    && app(AdminPermissionChecker::class)->currentAdminUser()?->isSuperAdmin())
                ->modalHeading('Refresh guild in TFS')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalContent(fn (GameGuild $record) => view('filament.guild-runtime-refresh',
                    ['guildId' => $record->id])),
        ];
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") Filament action factory. */
    private function getNameHoldAction(): Action
    {
        return Action::make('requireNameChange')->label('Require name change')->requiresConfirmation()
            ->schema([
                Textarea::make('reason')->label('Reason shown to the leader')->required()->maxLength(1000),
                Textarea::make('audit_reason')->label('Internal note')->maxLength(1000),
            ])
            ->visible(fn (GameGuild $record): bool => $record->name_hold_operation_id === null
                && $record->deleted_at === null && $record->source_missing_at === null
                && app(RequestGuildRename::class)->isEnabled()
                && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameGuildsRequireRename))
            ->action(function (GameGuild $record, array $data): void {
                $actor = app(AdminPermissionChecker::class)->currentAdminUser();
                abort_if($actor === null, 403);
                try {
                    app(RequireGuildRename::class)->apply(
                        $actor,
                        $record,
                        (string) $data['reason'],
                        (string) ($data['audit_reason'] ?? ''),
                    );
                    $record->refresh();
                    Notification::make()->title('Guild name change required.')->success()->send();
                } catch (GuildActionRejectedException $exception) {
                    Notification::make()->title($exception->getMessage())->warning()->send();
                }
            });
    }
}
