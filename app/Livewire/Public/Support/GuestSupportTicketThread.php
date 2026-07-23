<?php

declare(strict_types=1);

namespace App\Livewire\Public\Support;

use App\Application\Support\Data\ReplyToSupportTicketData;
use App\Application\Support\Exceptions\InvalidSupportGuestThreadAccessException;
use App\Application\Support\Exceptions\SupportTicketRateLimitExceededException;
use App\Application\Support\ReplyToSupportTicket;
use App\Application\Support\SupportConfiguration;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Models\Support\SupportTicket;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

final class GuestSupportTicketThread extends Component
{
    public int $ticketId;

    public string $threadToken = '';

    public string $replyBody = '';

    public string $humanChallengeToken = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(int $ticketId, string $threadToken): void
    {
        $this->ticketId = $ticketId;
        $this->threadToken = $threadToken;
    }

    public function reply(ReplyToSupportTicket $replyToSupportTicket): void
    {
        $this->resetErrorBag();
        $this->errorMessage = null;
        $this->statusMessage = null;

        try {
            $replyToSupportTicket->reply(new ReplyToSupportTicketData(
                ticket: $this->ticket(),
                body: $this->replyBody,
                ipAddress: request()->ip(),
                humanChallengeToken: $this->humanChallengeToken,
            ));
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());
            $this->errorMessage = $exception->getMessage();
            $this->dispatch('guest-support-thread-feedback');

            return;
        } catch (SupportTicketRateLimitExceededException|InvalidSupportGuestThreadAccessException $exception) {
            $this->errorMessage = $exception->getMessage();
            $this->dispatch('guest-support-thread-feedback');

            return;
        } catch (Throwable) {
            $this->errorMessage = 'We could not add your support reply right now. Please try again later.';
            $this->dispatch('guest-support-thread-feedback');

            return;
        } finally {
            $this->humanChallengeToken = '';
            $this->dispatch('human-challenge-reset', purpose: 'support-ticket-reply-guest');
        }

        $this->replyBody = '';
        $this->statusMessage = 'Reply added.';
        $this->dispatch('guest-support-thread-feedback');
    }

    public function render(): View
    {
        $supportConfig = app(SupportConfiguration::class);
        $ticket = $this->ticketForRender()->load([
            'messages' => fn ($query) => $query
                ->where('is_internal_note', false)
                ->with(['authorPublicUser', 'authorAdminUser', 'attachments'])
                ->orderBy('created_at'),
        ]);

        return view('livewire.public.support.guest-support-ticket-thread', [
            'ticket' => $ticket,
            'canReply' => ! $ticket->status->blocksReplies(),
            'showAdminNickname' => $supportConfig->publicThreadShowsAdminNickname(),
            'threadToken' => $this->threadToken,
        ]);
    }

    private function ticketForRender(): SupportTicket
    {
        /** @var SupportTicket $ticket */
        $ticket = SupportTicket::query()
            ->whereKey($this->ticketId)
            ->where(function ($query): void {
                $query
                    ->whereNull('public_user_id')
                    ->orWhere('public_access_mode', SupportTicketPublicAccessMode::ExternalSecurityReporter->value);
            })
            ->firstOrFail();

        return $ticket;
    }

    private function ticket(?SupportGuestThreadAccessManager $guestLinks = null): SupportTicket
    {
        $guestLinks ??= app(SupportGuestThreadAccessManager::class);

        /** @var SupportTicket $ticket */
        $ticket = SupportTicket::query()
            ->whereKey($this->ticketId)
            ->where(function ($query): void {
                $query
                    ->whereNull('public_user_id')
                    ->orWhere('public_access_mode', SupportTicketPublicAccessMode::ExternalSecurityReporter->value);
            })
            ->firstOrFail();

        $guestLinks->resolve($ticket, $this->threadToken);

        return $ticket;
    }
}
