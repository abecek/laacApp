<?php

declare(strict_types=1);

namespace App\Livewire\Public\Support;

use App\Application\Support\CreateSupportTicket;
use App\Application\Support\Data\CreateSupportTicketData;
use App\Application\Support\Exceptions\SupportTicketRateLimitExceededException;
use App\Application\Support\ResolveSupportTicketTemplate;
use App\Application\Support\SupportConfiguration;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use LogicException;
use Throwable;

/**
 * Exception-only imports document template failures and raise PHPMD's count above the runtime coupling threshold.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class SupportTicketForm extends Component
{
    use WithFileUploads;

    public string $category = 'general';

    public string $subject = '';

    public string $messageBody = '';

    public string $contactEmail = '';

    public string $gamePositionX = '';

    public string $gamePositionY = '';

    public string $gamePositionZ = '';

    /**
     * @var list<UploadedFile>
     */
    public array $attachmentFiles = [];

    public string $humanChallengeToken = '';

    public ?string $statusMessage = null;

    public ?string $ticketReference = null;

    public ?string $ticketUrl = null;

    public ?string $errorMessage = null;

    public string $mode = 'guest';

    /**
     * Seed authenticated account contact data only for the dedicated account support creation flow.
     *
     * @throws BindingResolutionException If a registered template cannot be constructed.
     * @throws LogicException If a registered template violates the contract.
     * @throws QueryException If the owner's template context cannot be read.
     */
    public function mount(ResolveSupportTicketTemplate $templates, string $mode = 'guest'): void
    {
        $this->mode = $mode === 'account' ? 'account' : 'guest';

        $user = $this->isAccountMode() ? auth()->user() : null;

        if ($user instanceof User) {
            $this->contactEmail = $user->email;
            $template = $templates->forUser($user, request()->query('template'), request()->query('context'));
            if ($template !== null) {
                $this->subject = $template->subject;
                $this->messageBody = $template->message;
                $this->category = $template->category->value;
            }
        }
    }

    /**
     * Render the public support form with explicit category options and feature flags.
     */
    public function render(SupportConfiguration $supportConfig): View
    {
        return view('livewire.public.support.support-ticket-form', [
            'allowsAttachments' => $this->isAccountMode() && auth()->check() && $supportConfig->attachmentsEnabled(),
            'attachmentMaxFiles' => $supportConfig->attachmentMaxFiles(),
            'attachmentMaxFileSizeKilobytes' => $supportConfig->attachmentMaxFileSizeKilobytes(),
            'categoryOptions' => $this->categoryOptions(),
            'isAuthenticatedUser' => $this->isAccountMode() && auth()->check(),
        ]);
    }

    /**
     * Create one support ticket through the application action and keep UI concerns local to the component.
     */
    public function submit(CreateSupportTicket $createSupportTicket): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->errorMessage = null;
        $this->statusMessage = null;
        $this->ticketReference = null;
        $this->ticketUrl = null;

        try {
            $ticket = $createSupportTicket->create($this->ticketData());
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());
            $this->dispatch('support-ticket-feedback');

            return;
        } catch (SupportTicketRateLimitExceededException $exception) {
            $this->errorMessage = $exception->getMessage();
            $this->dispatch('support-ticket-feedback');

            return;
        } catch (Throwable) {
            $this->errorMessage = 'We could not create your support ticket right now. Please try again later.';
            $this->dispatch('support-ticket-feedback');

            return;
        } finally {
            $this->resetHumanChallenge('support-ticket-create-'.$this->mode);
        }

        $this->finishSuccessfulSubmission($ticket);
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
     * Remove one selected screenshot before the support ticket is submitted.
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
     * Prevent stale file state from leaking into the next support request after a successful submission.
     */
    private function finishSuccessfulSubmission(SupportTicket $ticket): void
    {
        $this->statusMessage = 'We received your support request. '.
            'You will receive an email once our Support will take an action.';
        $this->ticketReference = $ticket->reference();
        $this->ticketUrl = $this->isAccountMode() ? public_route('account.support.show', $ticket) : null;
        $this->subject = '';
        $this->messageBody = '';
        $this->gamePositionX = '';
        $this->gamePositionY = '';
        $this->gamePositionZ = '';
        $this->attachmentFiles = [];
        $this->category = SupportTicketCategoryKey::General->value;

        if (! $this->isAccountMode()) {
            $this->contactEmail = '';
        }

        $this->dispatch('support-ticket-feedback');
    }

    /**
     * Build the application DTO with normalized scalar values and uploaded files.
     */
    private function ticketData(): CreateSupportTicketData
    {
        $user = $this->isAccountMode() ? auth()->user() : null;
        $authenticatedUser = $user instanceof User ? $user : null;

        return new CreateSupportTicketData(
            publicUser: $authenticatedUser,
            category: $this->category,
            subject: $this->subject,
            messageBody: $this->messageBody,
            contactEmail: $authenticatedUser !== null
                ? $authenticatedUser->email : $this->emptyToNull($this->contactEmail),
            gamePositionX: $this->nullableInteger($this->gamePositionX),
            gamePositionY: $this->nullableInteger($this->gamePositionY),
            gamePositionZ: $this->nullableInteger($this->gamePositionZ),
            attachmentFiles: $this->attachmentFiles,
            humanChallengeToken: $this->emptyToNull($this->humanChallengeToken),
            ipAddress: request()->ip(),
            userAgent: request()->userAgent(),
        );
    }

    /**
     * @return array<string, string>
     */
    private function categoryOptions(): array
    {
        return [
            SupportTicketCategoryKey::General->value => 'General support',
            SupportTicketCategoryKey::AccountAccess->value => 'Account access',
            SupportTicketCategoryKey::EmailVerification->value => 'Email verification',
        ];
    }

    private function isAccountMode(): bool
    {
        return $this->mode === 'account';
    }

    private function resetHumanChallenge(string $purpose): void
    {
        $this->humanChallengeToken = '';
        $this->dispatch('human-challenge-reset', purpose: $purpose);
    }

    private function emptyToNull(string $value): ?string
    {
        $trimmedValue = trim($value);

        return $trimmedValue === '' ? null : $trimmedValue;
    }

    private function nullableInteger(string $value): ?int
    {
        $trimmedValue = trim($value);

        return $trimmedValue === '' ? null : (int) $trimmedValue;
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
