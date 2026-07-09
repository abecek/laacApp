<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupportTickets\Pages;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Support\AddSupportTicketInternalNote;
use App\Application\Support\AssignSupportTicket;
use App\Application\Support\Data\AddSupportTicketInternalNoteData;
use App\Application\Support\Data\AssignSupportTicketData;
use App\Application\Support\Data\ReplyToSupportTicketData;
use App\Application\Support\ReplyToSupportTicket;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class ViewSupportTicket extends ViewRecord
{
    protected static string $resource = SupportTicketResource::class;

    /**
     * @return array<int, Action|EditAction>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')
                ->label('Reply')
                ->visible(fn (): bool => SupportTicketResource::canReply())
                ->schema([
                    Textarea::make('body')
                        ->label('Reply')
                        ->required()
                        ->minLength(2)
                        ->maxLength(5000)
                        ->rows(8),
                ])
                ->action(function (array $data): void {
                    $this->reply($data);
                }),
            Action::make('addNote')
                ->label('Add internal note')
                ->visible(fn (): bool => SupportTicketResource::canCreateNotes())
                ->schema([
                    Textarea::make('body')
                        ->label('Internal note')
                        ->required()
                        ->minLength(2)
                        ->maxLength(5000)
                        ->rows(8),
                ])
                ->action(function (array $data): void {
                    $this->addNote($data);
                }),
            Action::make('assign')
                ->label('Assign ticket')
                ->visible(fn (): bool => SupportTicketResource::canAssign())
                ->schema([
                    Select::make('assigned_admin_user_id')
                        ->label('Assigned admin')
                        ->options($this->assignableAdminOptions())
                        ->searchable()
                        ->placeholder('Unassigned'),
                ])
                ->fillForm(fn (): array => $this->assignmentFormData())
                ->action(function (array $data): void {
                    $this->assign($data);
                }),
            EditAction::make()
                ->visible(fn (): bool => SupportTicketResource::canEdit($this->getRecord())),
        ];
    }

    /**
     * Record explicit support detail views without logging ticket-list browsing.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->recordViewed();
    }

    /**
     * Store a minimal actor/target audit row for support ticket detail inspection.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function recordViewed(): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        if (! $actor instanceof AdminUser || ! $record instanceof SupportTicket) {
            return;
        }

        app(RecordAdminUserActivity::class)->record(
            $actor,
            AdminUserActivityType::SupportTicketViewed,
            'support_ticket',
            $record->getKey(),
            [
                'support_ticket_id' => $record->getKey(),
                'category' => $record->getRawOriginal('category'),
                'target_public_user_id' => $record->public_user_id,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function reply(array $data): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        assert($actor instanceof AdminUser);
        assert($record instanceof SupportTicket);

        app(ReplyToSupportTicket::class)->reply(new ReplyToSupportTicketData(
            ticket: $record,
            body: (string) ($data['body'] ?? ''),
            adminUser: $actor,
        ));

        $this->record = $record->refresh();

        Notification::make()
            ->success()
            ->title('Support reply saved')
            ->send();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function addNote(array $data): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        assert($actor instanceof AdminUser);
        assert($record instanceof SupportTicket);

        app(AddSupportTicketInternalNote::class)->add(new AddSupportTicketInternalNoteData(
            actor: $actor,
            ticket: $record,
            body: (string) ($data['body'] ?? ''),
        ));

        $this->record = $record->refresh();

        Notification::make()
            ->success()
            ->title('Internal note saved')
            ->send();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function assign(array $data): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        assert($actor instanceof AdminUser);
        assert($record instanceof SupportTicket);

        $assignedAdminUserId = $data['assigned_admin_user_id'] ?? null;
        $assignedAdminUser = $assignedAdminUserId === null || $assignedAdminUserId === ''
            ? null
            : AdminUser::query()->findOrFail($assignedAdminUserId);

        if ($assignedAdminUser !== null && ! $this->canBeAssignedToTicket($assignedAdminUser)) {
            throw ValidationException::withMessages([
                'assigned_admin_user_id' => 'Selected admin cannot access support tickets.',
            ]);
        }

        app(AssignSupportTicket::class)->assign(new AssignSupportTicketData(
            actor: $actor,
            ticket: $record,
            assignedAdminUser: $assignedAdminUser,
        ));

        $this->record = $record->refresh();

        Notification::make()
            ->success()
            ->title('Ticket assignment updated')
            ->send();
    }

    /**
     * @return array<int, string>
     */
    private function assignableAdminOptions(): array
    {
        return AdminUser::query()
            ->orderBy('nickname')
            ->get()
            ->filter(fn (AdminUser $adminUser): bool => $this->canBeAssignedToTicket($adminUser))
            ->pluck('nickname', 'id')
            ->mapWithKeys(static fn (string $nickname, int|string $id): array => [(int) $id => $nickname])
            ->all();
    }

    /**
     * @return array<string, int|null>
     */
    private function assignmentFormData(): array
    {
        $record = $this->getRecord();

        assert($record instanceof SupportTicket);

        return [
            'assigned_admin_user_id' => $record->assigned_admin_user_id,
        ];
    }

    private function canBeAssignedToTicket(AdminUser $adminUser): bool
    {
        return app(AdminPermissionChecker::class)
            ->can($adminUser, AdminPermissionKey::SupportTicketsView);
    }
}
