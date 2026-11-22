@use('App\Application\Support\SupportTicketLabels')

@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\Support\SupportTicket> $tickets */
    $locale = app()->getLocale();
@endphp

<div id="account-support-ticket-list" class="space-y-4 scroll-mt-24">
    @if ($tickets->isEmpty())
        <div class="rounded border border-stone-700 bg-stone-900/70 p-4 text-sm text-stone-300">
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
                    class="block rounded border border-stone-700 bg-stone-900/70 p-4 transition hover:border-amber-300"
                    href="{{ public_route('account.support.show', $ticket) }}"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs uppercase tracking-wide text-stone-500">{{ $ticket->reference() }}</p>
                            <h2 class="mt-1 truncate text-base font-semibold text-stone-100">{{ $ticket->subject }}</h2>
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-full border border-stone-700 bg-stone-900/80 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-stone-200">
                                    {{ $categoryLabel }}
                                </span>
                                <span class="text-sm text-stone-500">•</span>
                                <span class="inline-flex items-center rounded-full border border-amber-800/80 bg-amber-950/40 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-amber-200">
                                    {{ $statusLabel }}
                                </span>
                            </div>
                        </div>

                        <div class="text-sm text-stone-400 sm:text-right">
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
                {{ $tickets->links('themes.main.pagination.livewire', ['scrollTo' => '#account-support-ticket-list']) }}
            </div>
        @endif
    @endif
</div>
