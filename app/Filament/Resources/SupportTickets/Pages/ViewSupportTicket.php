<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupportTickets\Pages;

use App\Application\Account\CancelPendingPublicUserRecoveryKeyChange;
use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\ModeratePublicUserStatus;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Support\AddSupportTicketInternalNote;
use App\Application\Support\AssignSupportTicket;
use App\Application\Support\Data\AddSupportTicketInternalNoteData;
use App\Application\Support\Data\AssignSupportTicketData;
use App\Application\Support\Data\ReplyToSupportTicketData;
use App\Application\Support\EditSupportTicketMessage;
use App\Application\Support\LinkSupportTicketDuplicate;
use App\Application\Support\ReplyToSupportTicket;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Support\SupportReplyNotificationMode;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketStatus;
use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Models\AdminUser;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.ExcessiveClassComplexity")
 * @SuppressWarnings("PHPMD.TooManyMethods")
 */
class ViewSupportTicket extends ViewRecord
{
    protected static string $resource = SupportTicketResource::class;

    public ?int $editReplyMsgId = null;

    public string $editReplyBody = '';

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
                ->extraAttributes(['class' => 'hidden'])
                ->visible(fn (): bool => SupportTicketResource::canReply())
                ->schema([
                    Textarea::make('body')
                        ->label('Reply')
                        ->required()
                        ->minLength(2)
                        ->maxLength(5000)
                        ->rows(8),
                    Checkbox::make('send_notification_email')
                        ->label('Send email notification to the user')
                        ->default(true),
                    Radio::make('move_ticket_to_status')
                        ->label('Move ticket to Status:')
                        ->options($this->replyStatusOptions())
                        ->default(SupportTicketStatus::WaitingUser->value),
                ])
                ->action(function (array $data): void {
                    $this->reply($data);
                }),
            Action::make('addNote')
                ->label('Add internal note')
                ->extraAttributes(['class' => 'hidden'])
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
            Action::make('stopRecoveryKeyChange')
                ->label('Stop pending recovery key change')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->canStopPendingRecoveryKeyChange())
                ->action(function (): void {
                    $this->stopPendingRecoveryKeyChange();
                }),
            Action::make('suspendPublicUser')
                ->label('Suspend public user')
                ->color('danger')
                ->requiresConfirmation()
                ->schema([
                    Textarea::make('reason')
                        ->label('Reason')
                        ->maxLength(500)
                        ->rows(3),
                ])
                ->visible(fn (): bool => $this->canSuspendPublicUser())
                ->action(function (array $data): void {
                    $this->suspendPublicUser($data);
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
            Action::make('linkDuplicate')
                ->label('Link duplicate')
                ->visible(fn (): bool => SupportTicketResource::canUpdateStatus())
                ->schema([
                    Select::make('duplicate_ticket_id')
                        ->label('Duplicate ticket')
                        ->searchable()
                        ->required()
                        ->getSearchResultsUsing(fn (string $search): array => $this->duplicateTicketSearchResults($search))
                        ->getOptionLabelUsing(fn (mixed $value): ?string => $this->duplicateTicketLabel($value)),
                ])
                ->action(function (array $data): void {
                    $this->linkDuplicate($data);
                }),
            EditAction::make()
                ->visible(fn (): bool => SupportTicketResource::canEdit($this->getRecord())),
        ];
    }

    /**
     * Suspend the public account linked to this support ticket.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function suspendPublicUser(array $data): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        assert($actor instanceof AdminUser);
        assert($record instanceof SupportTicket);

        $publicUser = $record->publicUser()->first();

        if (! $publicUser instanceof User) {
            throw ValidationException::withMessages([
                'publicUser' => 'This ticket is not linked to a public user.',
            ]);
        }

        app(ModeratePublicUserStatus::class)->changeStatus(
            $actor,
            $publicUser,
            PublicUserStatus::Suspended->value,
            $this->supportTicketSuspensionReason($record, $data),
        );

        $this->record = $record->refresh();

        Notification::make()
            ->success()
            ->title('Public user suspended')
            ->send();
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
     * Expose the currently editable admin reply for the inline conversation CTA.
     */
    public function editableAdminMessageId(): ?int
    {
        return $this->editableAdminMessage()?->getKey();
    }

    /**
     * Start inline editing from the concrete message card in the conversation timeline.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function startEditingAdminReply(int $messageId): void
    {
        $message = $this->editableAdminMessage();

        if ($message === null || (int) $message->getKey() !== $messageId) {
            throw ValidationException::withMessages([
                'editReplyBody' => 'There is no editable admin reply in this thread right now.',
            ]);
        }

        $this->editReplyMsgId = (int) $message->getKey();
        $this->editReplyBody = $message->body;
    }

    /**
     * Clear the inline edit state without changing the underlying support message.
     */
    public function cancelEditingAdminReply(): void
    {
        $this->editReplyMsgId = null;
        $this->editReplyBody = '';
    }

    /**
     * Save the inline admin reply edit while keeping all editability rules in the application action.
     *
     * @throws ValidationException
     */
    public function saveEditingAdminReply(): void
    {
        if ($this->editReplyMsgId === null) {
            return;
        }

        $this->editLastReply([
            'body' => $this->editReplyBody,
        ]);

        $this->editReplyMsgId = null;
        $this->editReplyBody = '';
    }

    /**
     * Remove one duplicate relation from the current ticket detail view.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function unlinkDuplicate(int $ticketId): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        assert($actor instanceof AdminUser);
        assert($record instanceof SupportTicket);

        app(LinkSupportTicketDuplicate::class)->unlink($actor, $record, $ticketId);

        $this->record = $record->refresh();

        Notification::make()
            ->success()
            ->title('Duplicate link removed')
            ->send();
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

        if (! ($actor instanceof AdminUser && $record instanceof SupportTicket)) {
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
            notificationMode: SupportReplyNotificationMode::fromSendEmailFlag(
                (bool) ($data['send_notification_email'] ?? true),
            ),
            moveTicketToStatus: $this->replyStatusValue($data['move_ticket_to_status'] ?? null),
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
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function linkDuplicate(array $data): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        assert($actor instanceof AdminUser);
        assert($record instanceof SupportTicket);

        app(LinkSupportTicketDuplicate::class)->link(
            $actor,
            $record,
            (int) ($data['duplicate_ticket_id'] ?? 0),
        );

        $this->record = $record->refresh();

        Notification::make()
            ->success()
            ->title('Duplicate ticket linked')
            ->send();
    }

    /**
     * Stop the pending recovery-key change reported by this security ticket.
     *
     * @throws Throwable
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function stopPendingRecoveryKeyChange(): void
    {
        $actor = Filament::auth()->user();
        $pendingChange = $this->pendingRecoveryKeyChange();

        assert($actor instanceof AdminUser);

        if ($pendingChange === null) {
            throw ValidationException::withMessages([
                'recoveryKey' => 'There is no pending recovery key change linked to this ticket.',
            ]);
        }

        app(CancelPendingPublicUserRecoveryKeyChange::class)->cancel($actor, $pendingChange);

        $this->record = $this->getRecord()->refresh();

        Notification::make()
            ->success()
            ->title('Pending recovery key change stopped')
            ->send();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function editLastReply(array $data): void
    {
        $actor = Filament::auth()->user();
        $message = $this->editableAdminMessage();

        assert($actor instanceof AdminUser);

        if ($message === null) {
            throw ValidationException::withMessages([
                'body' => 'There is no editable admin reply in this thread right now.',
            ]);
        }

        app(EditSupportTicketMessage::class)->editByAdmin(
            $message,
            $actor,
            (string) ($data['body'] ?? ''),
        );

        $this->record = $this->getRecord()->refresh();

        Notification::make()
            ->success()
            ->title('Support reply updated')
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
     * @return array<string, string>
     */
    private function replyStatusOptions(): array
    {
        return [
            '__keep' => 'Don\'t change the status',
            SupportTicketStatus::WaitingUser->value => 'Waiting User',
            SupportTicketStatus::Resolved->value => 'Resolved',
            SupportTicketStatus::Rejected->value => 'Rejected',
            SupportTicketStatus::Duplicated->value => 'Duplicated',
        ];
    }

    private function replyStatusValue(mixed $value): ?string
    {
        if (! is_string($value) || $value === '__keep' || $value === '') {
            return null;
        }

        return $value;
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

    /**
     * Only dedicated recovery-key security tickets with a linked pending change can stop the process.
     */
    private function canStopPendingRecoveryKeyChange(): bool
    {
        $record = $this->getRecord();

        return $record instanceof SupportTicket
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::PublicUsersRecoveryKeyChangesStop)
            && $record->category === SupportTicketCategoryKey::RecoveryKeyChangeSecurity
            && $this->pendingRecoveryKeyChange() !== null;
    }

    /**
     * Allow direct suspension from support review only for "This was not me" security tickets.
     */
    private function canSuspendPublicUser(): bool
    {
        $record = $this->getRecord();

        if (! $record instanceof SupportTicket || $record->public_user_id === null) {
            return false;
        }

        if (! $record->category->allowsExternalGuestThreadAccess()) {
            return false;
        }

        if (! app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::PublicUsersStatusSuspend)) {
            return false;
        }

        $publicUser = $record->publicUser()->first();

        return $publicUser instanceof User
            && $publicUser->getRawOriginal('status') !== PublicUserStatus::Suspended->value;
    }

    /**
     * Keep support-ticket suspension audit context concise and tied to the ticket reference.
     *
     * @param  array<string, mixed>  $data
     */
    private function supportTicketSuspensionReason(SupportTicket $ticket, array $data): string
    {
        $reason = trim((string) ($data['reason'] ?? ''));

        return $reason === ''
            ? 'Suspended from support ticket '.$ticket->reference().'.'
            : 'Suspended from support ticket '.$ticket->reference().': '.$reason;
    }

    /**
     * Resolve the pending recovery-key change linked to the current security ticket.
     */
    private function pendingRecoveryKeyChange(): ?UserRecoveryKeyChangeRequest
    {
        $record = $this->getRecord();

        if (! $record instanceof SupportTicket || $record->public_user_id === null) {
            return null;
        }

        /** @var UserRecoveryKeyChangeRequest|null $changeRequest */
        $changeRequest = UserRecoveryKeyChangeRequest::query()
            ->where('user_id', $record->public_user_id)
            ->where('cancellation_support_ticket_id', $record->getKey())
            ->where('status', RecoveryKeyChangeStatus::Pending->value)
            ->latest('requested_at')
            ->first();

        return $changeRequest;
    }

    /**
     * @return array<int, string>
     */
    private function duplicateTicketSearchResults(string $search): array
    {
        $record = $this->getRecord();
        $normalizedSearch = trim($search);

        assert($record instanceof SupportTicket);

        if (mb_strlen($normalizedSearch) < 2) {
            return [];
        }

        return SupportTicket::query()
            ->whereKeyNot($record->getKey())
            ->where(function ($query) use ($normalizedSearch): void {
                $query
                    ->where('id', (int) ltrim($normalizedSearch, '#ST-0'))
                    ->orWhere('subject', 'like', '%'.$normalizedSearch.'%')
                    ->orWhere('contact_email', 'like', '%'.$normalizedSearch.'%');
            })
            ->orderByDesc('last_activity_at')
            ->limit(20)
            ->get()
            ->mapWithKeys(fn (SupportTicket $ticket): array => [
                (int) $ticket->getKey() => $this->formatDuplicateTicketOption($ticket),
            ])
            ->all();
    }

    private function duplicateTicketLabel(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        $ticket = SupportTicket::query()->find((int) $value);

        return $ticket instanceof SupportTicket ? $this->formatDuplicateTicketOption($ticket) : null;
    }

    private function formatDuplicateTicketOption(SupportTicket $ticket): string
    {
        return sprintf('%s - %s', $ticket->reference(), $ticket->subject);
    }

    private function editableAdminMessage(): ?SupportTicketMessage
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        if (! $actor instanceof AdminUser || ! $record instanceof SupportTicket) {
            return null;
        }

        $message = $record->messages()
            ->where('author_type', 'admin_user')
            ->where('author_admin_user_id', $actor->getKey())
            ->where('is_internal_note', false)
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if (! $message instanceof SupportTicketMessage) {
            return null;
        }

        try {
            app(EditSupportTicketMessage::class)->ensureEditableByAdmin($message, $actor);

            return $message;
        } catch (ValidationException) {
            return null;
        }
    }
}
