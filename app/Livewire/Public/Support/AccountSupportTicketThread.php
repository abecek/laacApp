<?php

declare(strict_types=1);

namespace App\Livewire\Public\Support;

use App\Application\Support\Data\ReplyToSupportTicketData;
use App\Application\Support\EditSupportTicketMessage;
use App\Application\Support\Exceptions\SupportTicketRateLimitExceededException;
use App\Application\Support\ReplyToSupportTicket;
use App\Application\Support\SupportConfiguration;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Throwable;

final class AccountSupportTicketThread extends Component
{
    use WithFileUploads;

    public int $ticketId;

    public string $replyBody = '';

    /**
     * @var list<UploadedFile>
     */
    public array $attachmentFiles = [];

    public string $humanChallengeToken = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public ?int $editingMessageId = null;

    public string $editingBody = '';

    /**
     * Make the ticket identifier explicit so the page stays route-driven instead of serializing whole models.
     */
    public function mount(int $ticketId): void
    {
        $this->ticketId = $ticketId;
    }

    /**
     * Reply to the authenticated user's own support ticket and refresh the thread state.
     */
    public function reply(ReplyToSupportTicket $replyToSupportTicket): void
    {
        $this->resetErrorBag();
        $this->errorMessage = null;
        $this->statusMessage = null;

        /** @var User $user */
        $user = auth()->user();

        try {
            $replyToSupportTicket->reply(new ReplyToSupportTicketData(
                ticket: $this->ticket(),
                body: $this->replyBody,
                attachmentFiles: $this->attachmentFiles,
                publicUser: $user,
                ipAddress: request()->ip(),
                humanChallengeToken: $this->humanChallengeToken,
            ));
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());
            $this->errorMessage = $exception->validator->errors()->first();
            $this->dispatch('account-support-thread-feedback');

            return;
        } catch (SupportTicketRateLimitExceededException $exception) {
            $this->errorMessage = $exception->getMessage();
            $this->dispatch('account-support-thread-feedback');

            return;
        } catch (Throwable) {
            $this->errorMessage = 'We could not add your support reply right now. Please try again later.';
            $this->dispatch('account-support-thread-feedback');

            return;
        } finally {
            $this->humanChallengeToken = '';
            $this->dispatch('human-challenge-reset', purpose: 'support-ticket-reply-account');
        }

        $this->replyBody = '';
        $this->attachmentFiles = [];
        $this->statusMessage = 'Reply added.';
        $this->dispatch('account-support-thread-feedback');
    }

    /**
     * Start editing the authenticated user's own last support message when still allowed.
     */
    public function startEditingLastMessage(int $messageId, EditSupportTicketMessage $editor): void
    {
        $this->resetErrorBag();
        $this->errorMessage = null;
        $this->statusMessage = null;

        /** @var User $user */
        $user = auth()->user();

        $message = $this->ticket()->messages()->whereKey($messageId)->firstOrFail();
        $editor->ensureEditableByPublicUser($message, $user);

        $this->editingMessageId = (int) $message->getKey();
        $this->editingBody = $message->body;
    }

    public function cancelEditing(): void
    {
        $this->editingMessageId = null;
        $this->editingBody = '';
    }

    public function saveEdit(EditSupportTicketMessage $editor): void
    {
        $this->resetErrorBag();
        $this->errorMessage = null;
        $this->statusMessage = null;

        if ($this->editingMessageId === null) {
            return;
        }

        /** @var User $user */
        $user = auth()->user();

        try {
            $message = $this->ticket()->messages()->whereKey($this->editingMessageId)->firstOrFail();
            $editor->editByPublicUser($message, $user, $this->editingBody);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());
            $this->errorMessage = $exception->validator->errors()->first();
            $this->dispatch('account-support-thread-feedback');

            return;
        } catch (Throwable) {
            $this->errorMessage = 'We could not update your support message right now. Please try again later.';
            $this->dispatch('account-support-thread-feedback');

            return;
        }

        $this->editingMessageId = null;
        $this->editingBody = '';
        $this->statusMessage = 'Support message updated.';
        $this->dispatch('account-support-thread-feedback');
    }

    /**
     * Keep the selected attachment list stable when the browser re-sends the same files.
     */
    public function updatedAttachmentFiles(): void
    {
        $uniqueAttachments = [];
        $seenAttachmentKeys = [];

        foreach ($this->attachmentFiles as $attachmentFile) {
            $attachmentKey = $this->attachmentIdentity($attachmentFile);

            if (isset($seenAttachmentKeys[$attachmentKey])) {
                continue;
            }

            $seenAttachmentKeys[$attachmentKey] = true;
            $uniqueAttachments[] = $attachmentFile;
        }

        $this->attachmentFiles = $uniqueAttachments;
    }

    /**
     * Remove one selected screenshot before the reply is submitted.
     */
    public function removeAttachment(int $attachmentIndex): void
    {
        if (! array_key_exists($attachmentIndex, $this->attachmentFiles)) {
            return;
        }

        unset($this->attachmentFiles[$attachmentIndex]);
        $this->attachmentFiles = array_values($this->attachmentFiles);
    }

    /**
     * Render one authenticated user's thread without internal notes.
     */
    public function render(SupportConfiguration $supportConfig): View
    {
        $ticket = $this->ticket()->load([
            'assignedAdminUser',
            'messages' => fn ($query) => $query
                ->where('is_internal_note', false)
                ->with(['authorPublicUser', 'authorAdminUser', 'attachments'])
                ->orderBy('created_at'),
        ]);

        return view('livewire.public.support.account-support-ticket-thread', [
            'ticket' => $ticket,
            'allowsAttachments' => $supportConfig->attachmentsEnabled(),
            'attachmentMaxFiles' => $supportConfig->attachmentMaxFiles(),
            'attachmentMaxFileSizeKilobytes' => $supportConfig->attachmentMaxFileSizeKilobytes(),
            'canReply' => ! $ticket->status->blocksReplies(),
            'showAdminNickname' => $supportConfig->publicThreadShowsAdminNickname(),
            'editableMessageId' => $this->editableMessageId($ticket, $supportConfig),
        ]);
    }

    /**
     * Resolve the authenticated user's own ticket or fail as not found.
     */
    private function ticket(): SupportTicket
    {
        /** @var User $user */
        $user = auth()->user();

        return SupportTicket::query()
            ->whereKey($this->ticketId)
            ->where('public_user_id', $user->getKey())
            ->where('public_access_mode', SupportTicketPublicAccessMode::AccountUser->value)
            ->firstOrFail();
    }

    /**
     * Build a pragmatic identity for pre-submit attachment deduplication in the Livewire state bag.
     */
    private function attachmentIdentity(UploadedFile $attachmentFile): string
    {
        return implode('|', [
            $attachmentFile->getClientOriginalName(),
            (string) $attachmentFile->getSize(),
            $attachmentFile->getClientMimeType(),
        ]);
    }

    private function editableMessageId(SupportTicket $ticket, SupportConfiguration $supportConfig): ?int
    {
        if ($supportConfig->publicMessageEditWindowSeconds() === 0) {
            return null;
        }

        /** @var User $user */
        $user = auth()->user();
        $latestMessage = $ticket->messages->last();

        if ($latestMessage === null) {
            return null;
        }

        if ($latestMessage->is_internal_note || $latestMessage->getRawOriginal('author_type') !== 'public_user') {
            return null;
        }

        if ((int) $latestMessage->author_public_user_id !== (int) $user->getKey()) {
            return null;
        }

        if (
            $latestMessage->created_at === null ||
            $latestMessage->created_at->lt(now()->subSeconds($supportConfig->publicMessageEditWindowSeconds()))
        ) {
            return null;
        }

        return (int) $latestMessage->getKey();
    }
}
