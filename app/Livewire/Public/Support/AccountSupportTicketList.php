<?php

declare(strict_types=1);

namespace App\Livewire\Public\Support;

use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

final class AccountSupportTicketList extends Component
{
    use WithPagination;

    private const int TICKETS_PER_PAGE = 5;

    /**
     * Render the authenticated user's support ticket list ordered by newest activity first.
     */
    public function render(): View
    {
        /** @var User $user */
        $user = auth()->user();

        $tickets = SupportTicket::query()
            ->where('public_user_id', $user->getKey())
            ->where('public_access_mode', SupportTicketPublicAccessMode::AccountUser->value)
            ->with('assignedAdminUser')
            ->orderByDesc('last_activity_at')
            ->orderByDesc('created_at')
            ->paginate(self::TICKETS_PER_PAGE, ['*'], 'support_tickets_page');

        return view('livewire.public.support.account-support-ticket-list', [
            'tickets' => $tickets,
        ]);
    }
}
