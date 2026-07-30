@php
    /** @var \App\Models\Support\SupportTicket $record */
    /** @var \App\Filament\Resources\SupportTickets\Pages\ViewSupportTicket $livewire */
    $linkedDuplicates = $record->linkedDuplicateTickets();
@endphp

<style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    .laac-support-linked-duplicates {
        border: 1px solid var(--gray-700);
        border-radius: 0.75rem;
        display: grid;
        gap: 0.75rem;
        padding: 1rem;
    }

    .laac-support-linked-duplicates-header {
        align-items: center;
        display: flex;
        gap: 0.75rem;
        justify-content: space-between;
    }

    .laac-support-linked-duplicates-title {
        color: var(--gray-100);
        font-size: 0.875rem;
        font-weight: 700;
    }

    .laac-support-linked-duplicate {
        align-items: center;
        display: flex;
        gap: 0.75rem;
        justify-content: space-between;
    }

    .laac-support-linked-duplicate-title {
        color: var(--gray-100);
        font-size: 0.875rem;
        font-weight: 600;
    }

    .laac-support-linked-duplicate-meta {
        color: var(--gray-400);
        font-size: 0.75rem;
        margin-top: 0.125rem;
    }

    .laac-support-linked-duplicate-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        justify-content: flex-end;
    }

    .laac-support-linked-duplicate-button {
        border: 1px solid var(--gray-700);
        border-radius: 0.5rem;
        color: var(--gray-200);
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1rem;
        padding: 0.375rem 0.75rem;
    }

    .laac-support-linked-duplicate-button:hover {
        border-color: var(--primary-400);
        color: var(--primary-300);
    }
</style>

<div class="laac-support-linked-duplicates">
    <div class="laac-support-linked-duplicates-header">
        <div class="laac-support-linked-duplicates-title">Linked duplicates</div>

        @if (\App\Filament\Resources\SupportTickets\SupportTicketResource::canUpdateStatus())
            <x-filament::button
                size="sm"
                wire:click="mountAction('linkDuplicate')"
            >
                Link duplicate
            </x-filament::button>
        @endif
    </div>

    @forelse ($linkedDuplicates as $duplicateTicket)
        <div class="laac-support-linked-duplicate">
            <div>
                <div class="laac-support-linked-duplicate-title">
                    {{ $duplicateTicket->reference() }} - {{ $duplicateTicket->subject }}
                </div>
                <div class="laac-support-linked-duplicate-meta">
                    {{ \Illuminate\Support\Str::headline($duplicateTicket->status->value) }}
                    @if ($duplicateTicket->last_activity_at !== null)
                        · last activity {{ $duplicateTicket->last_activity_at->diffForHumans() }}
                    @endif
                </div>
            </div>

            <div class="laac-support-linked-duplicate-actions">
                <a
                    class="laac-support-linked-duplicate-button"
                    href="{{ \App\Filament\Resources\SupportTickets\SupportTicketResource::getUrl('view', ['record' => $duplicateTicket]) }}"
                >
                    Open
                </a>
                @if (\App\Filament\Resources\SupportTickets\SupportTicketResource::canUpdateStatus())
                    <button
                        class="laac-support-linked-duplicate-button"
                        type="button"
                        wire:click="unlinkDuplicate({{ $duplicateTicket->getKey() }})"
                    >
                        Unlink
                    </button>
                @endif
            </div>
        </div>
    @empty
        <div class="laac-support-linked-duplicate-meta">No linked duplicates.</div>
    @endforelse
</div>
