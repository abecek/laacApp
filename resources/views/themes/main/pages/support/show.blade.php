@php
    /** @var \App\Models\Support\SupportTicket $ticket */
    /** @var string $guestThreadToken */
    $categoryLabel = \Illuminate\Support\Str::headline($ticket->category->value);
    $statusLabel = \Illuminate\Support\Str::headline($ticket->status->value);
@endphp

<section class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <header>
            <p class="text-sm font-semibold uppercase tracking-wide text-amber-300">{{ $ticket->reference() }}</p>
            <h2 class="mt-3 text-2xl font-bold text-white">{{ $ticket->subject }}</h2>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full border border-stone-700 bg-stone-900/80 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-stone-200">
                    {{ $categoryLabel }}
                </span>
                <span class="text-sm text-stone-500">•</span>
                <span class="inline-flex items-center rounded-full border border-amber-800/80 bg-amber-950/40 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-amber-200">
                    {{ $statusLabel }}
                </span>
            </div>
        </header>

        <a
            class="inline-flex items-center rounded border border-stone-700 bg-stone-900/70 px-4 py-2 text-sm font-semibold text-stone-100 transition hover:border-amber-300 hover:text-amber-200"
            href="{{ public_route('support.index') }}"
        >
            Back to support
        </a>
    </div>

    <livewire:public.support.guest-support-ticket-thread :ticket-id="$ticket->getKey()" :thread-token="$guestThreadToken" />
</section>
