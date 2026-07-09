@php
    /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Support\SupportTicket> $tickets */
@endphp

<div class="space-y-4">
    @if ($tickets->isEmpty())
        <div class="rounded border border-stone-700 bg-stone-900/70 p-4 text-sm text-stone-300">
            You have not created any authenticated support tickets yet.
        </div>
    @else
        <div class="space-y-3">
            @foreach ($tickets as $ticket)
                <a
                    class="block rounded border border-stone-700 bg-stone-900/70 p-4 transition hover:border-amber-300"
                    href="{{ route('account.support.show', $ticket) }}"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs uppercase tracking-wide text-stone-500">{{ $ticket->reference() }}</p>
                            <h2 class="mt-1 truncate text-base font-semibold text-stone-100">{{ $ticket->subject }}</h2>
                            <p class="mt-2 text-sm text-stone-400">
                                {{ str_replace('_', ' ', $ticket->category->value) }} · {{ str_replace('_', ' ', $ticket->status->value) }}
                            </p>
                        </div>

                        <div class="text-sm text-stone-400 sm:text-right">
                            <p>Created {{ $ticket->created_at?->diffForHumans() }}</p>
                            <p class="mt-1">Last activity {{ $ticket->last_activity_at?->diffForHumans() ?? 'n/a' }}</p>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
