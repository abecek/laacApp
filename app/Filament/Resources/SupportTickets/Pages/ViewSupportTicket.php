<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupportTickets\Pages;

use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ViewRecord;

class ViewSupportTicket extends ViewRecord
{
    protected static string $resource = SupportTicketResource::class;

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
}
