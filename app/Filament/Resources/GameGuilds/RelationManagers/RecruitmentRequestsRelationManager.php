<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\RelationManagers;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameGuild\Admin\RejectGuildRecruitmentAsAdmin;
use App\Application\GameGuild\Recruitment\ListGuildRecruitmentRequests;
use App\Application\GameGuild\ViewModels\GuildRecruitmentClosureMessages;
use App\Application\GameGuild\ViewModels\GuildRecruitmentLabels;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\AdminUser;
use App\Models\GameGuild\GuildRecruitmentRequest;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class RecruitmentRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'recruitmentRequests';

    protected static ?string $title = 'Recruitment';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('character_id')->label('TFS character ID')->searchable(),
            TextColumn::make('kind')->badge()->formatStateUsing(
                fn (string $state): string => app(GuildRecruitmentLabels::class)->kind($state),
            ),
            TextColumn::make('state')->badge()->formatStateUsing(
                fn (string $state): string => app(GuildRecruitmentLabels::class)->state($state),
            ),
            ReasonColumn::make('message')->label('Message'),
            ReasonColumn::make('superseded_reason')->label('Closure reason')
                ->state(fn (GuildRecruitmentRequest $record): ?string => app(GuildRecruitmentClosureMessages::class)
                    ->forRequest($record)),
            TextColumn::make('created_at')->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextColumn::make('expires_at')->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextColumn::make('decided_at')->label('Closed at (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->filters([SelectFilter::make('state')->options(collect(ListGuildRecruitmentRequests::STATES)
            ->mapWithKeys(fn (string $state): array => [$state => app(GuildRecruitmentLabels::class)->state($state)])
            ->all())])
            ->recordActions([Action::make('reject')->color('danger')->requiresConfirmation()
                ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                ->visible(fn (GuildRecruitmentRequest $record): bool => in_array($record->state,
                    ['pending', 'officer_review'], true) && app(AdminPermissionChecker::class)
                    ->currentCan(AdminPermissionKey::GameGuildsRecruitmentManage))
                ->action(function (GuildRecruitmentRequest $record, array $data): void {
                    $actor = Filament::auth()->user();
                    assert($actor instanceof AdminUser);
                    app(RejectGuildRecruitmentAsAdmin::class)->reject($actor, $record, $data['reason']);
                })])->defaultSort('created_at', 'desc')->paginated([10, 25, 50]);
    }
}
