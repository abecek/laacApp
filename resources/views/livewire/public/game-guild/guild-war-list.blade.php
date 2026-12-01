<div class="min-w-0 space-y-5">
    <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('War status') }}">
        @foreach (['all' => 'All wars', 'active' => 'In progress', 'ended' => 'Finished'] as $value => $label)
            <button type="button" wire:click="$set('status', '{{ $value }}')"
                aria-pressed="{{ $selectedStatus === $value ? 'true' : 'false' }}"
                @class(['min-h-11 rounded border px-4 py-2 text-sm font-semibold transition
                    focus-visible:outline-2 focus-visible:outline-laac-accent',
                    'border-laac-accent-border/60 bg-laac-accent-surface/40 text-laac-accent-text' => $selectedStatus === $value,
                    'border-laac-border bg-laac-canvas/30 text-laac-body hover:border-laac-accent-border/50'
                        => $selectedStatus !== $value])>
                {{ __($label) }}
            </button>
        @endforeach
    </div>
    <ul class="space-y-4" aria-label="{{ __('Guild wars') }}" wire:loading.class="opacity-60">
        @forelse ($wars as $war)
            @php($card = $cards[$war->id])
            <li wire:key="war-card-{{ $card->id }}" class="min-w-0">
                <x-guild.war-card :$card />
            </li>
        @empty
            <li class="rounded-lg border border-dashed border-laac-border p-8 text-center text-laac-muted">
                {{ __('No recorded wars.') }}
            </li>
        @endforelse
    </ul>
    {{ $wars->onEachSide(1)->links() }}
</div>
