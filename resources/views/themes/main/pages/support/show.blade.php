@php
    /** @var \App\Models\Support\SupportTicket $ticket */
    /** @var string $guestThreadToken */
    $categoryLabel = \Illuminate\Support\Str::headline($ticket->category->value);
    $statusLabel = \Illuminate\Support\Str::headline($ticket->status->value);
@endphp

<section class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <header>
            <p class="text-sm font-semibold uppercase tracking-wide text-laac-accent">{{ $ticket->reference() }}</p>
            <h2 class="mt-3 text-2xl font-bold text-laac-heading">{{ $ticket->subject }}</h2>

            <x-support.ticket-badges :$categoryLabel :$statusLabel class="mt-4" />
        </header>

        <a
            class="laac-link inline-flex items-center rounded border border-laac-border bg-laac-surface/70 px-4 py-2
                text-sm font-semibold text-laac-text transition hover:border-laac-accent hover:text-laac-accent-text"
            href="{{ public_route('support.index') }}"
        >
            {{ __('Back to support') }}
        </a>
    </div>

    <livewire:public.support.guest-support-ticket-thread :ticket-id="$ticket->getKey()" :thread-token="$guestThreadToken" />
</section>
