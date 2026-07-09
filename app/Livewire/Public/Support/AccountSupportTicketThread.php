<?php

declare(strict_types=1);

namespace App\Livewire\Public\Support;

use App\Application\Support\Data\ReplyToSupportTicketData;
use App\Application\Support\Exceptions\SupportTicketRateLimitExceededException;
use App\Application\Support\ReplyToSupportTicket;
use App\Application\Support\SupportConfiguration;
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

    public string $captchaResponse = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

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
            ));
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());
            $this->errorMessage = $exception->getMessage();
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
        }

        $this->replyBody = '';
        $this->attachmentFiles = [];
        $this->statusMessage = 'Reply added.';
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
            'captchaEnabled' => $supportConfig->captchaEnabled(),
            'showAdminNickname' => $supportConfig->publicThreadShowsAdminNickname(),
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
}
