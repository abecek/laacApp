@php
    /** @var \App\Models\Support\SupportTicket $ticket */
@endphp

<section class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        @include('themes.main.partials.content.section-header', [
            'eyebrow' => $ticket->reference(),
            'title' => $ticket->subject,
            'description' => str_replace('_', ' ', $ticket->category->value) . ' · ' . str_replace('_', ' ', $ticket->status->value),
        ])

        <a
            class="inline-flex items-center rounded border border-stone-700 bg-stone-900/70 px-4 py-2 text-sm font-semibold text-stone-100 transition hover:border-amber-300 hover:text-amber-200"
            href="{{ route('account.support.index') }}"
        >
            Back to tickets
        </a>
    </div>

    <livewire:public.support.account-support-ticket-thread :ticket-id="$ticket->getKey()" />
</section>
