<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupportTickets\Pages;

use App\Application\Support\ChangeSupportTicketStatus;
use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditSupportTicket extends EditRecord
{
    protected static string $resource = SupportTicketResource::class;

    /**
     * Keep only support-status-safe fields on the first admin edit form.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            'category' => $data['category'],
            'status' => $data['status'],
            'priority' => $data['priority'],
        ];
    }

    /**
     * Change only the support ticket status through an audited application action.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = Filament::auth()->user();

        assert($actor instanceof AdminUser);
        assert($record instanceof SupportTicket);

        return app(ChangeSupportTicketStatus::class)->change(
            $actor,
            $record,
            (string) $data['status'],
            (string) $data['category'],
            isset($data['priority']) && $data['priority'] !== '' ? (string) $data['priority'] : null,
        );
    }
}
