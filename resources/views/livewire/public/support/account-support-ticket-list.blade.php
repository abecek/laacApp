@use('App\Application\Support\SupportTicketLabels')

@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\Support\SupportTicket> $tickets */
    $locale = app()->getLocale();
@endphp

<div id="account-support-ticket-list" class="space-y-4 scroll-mt-24">
    @if ($tickets->isEmpty())
        <div class="laac-panel text-sm text-laac-body">
            {{ __('You have not created any authenticated support tickets yet.') }}
        </div>
    @else
        <div class="space-y-3">
            @foreach ($tickets as $ticket)
                @php
                    $categoryLabel = __(SupportTicketLabels::category($ticket->category));
                    $statusLabel = __(SupportTicketLabels::status($ticket->status));
                @endphp

                <a
                    class="block rounded border border-laac-border bg-laac-surface/70 p-4 transition hover:border-laac-accent"
                    href="{{ public_route('account.support.show', $ticket) }}"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs uppercase tracking-wide text-laac-dim">{{ $ticket->reference() }}</p>
                            <h2 class="mt-1 truncate text-base font-semibold text-laac-heading">{{ $ticket->subject }}</h2>
                            <x-support.ticket-badges :$categoryLabel :$statusLabel class="mt-3" />
                        </div>

                        <div class="text-sm text-laac-muted sm:text-right">
                            <p>{{ __('Created :time', ['time' => SupportTicketLabels::relativeTime($ticket->created_at, $locale)]) }}</p>
                            <p class="mt-1">{{ __('Last activity :time', [
                                'time' => SupportTicketLabels::relativeTime($ticket->last_activity_at, $locale) ?? __('Unknown'),
                            ]) }}</p>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        @if ($tickets->hasPages())
            <div class="mt-4">
                {{ $tickets->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#account-support-ticket-list']) }}
            </div>
        @endif
    @endif
</div>
