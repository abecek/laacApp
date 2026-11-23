<section class="min-w-0 space-y-6">
    <x-house.profile :$house :$presentation :$owner />
    @if (auth()->check() && config('game-houses.mode') === 'read_write'
        && (config('game-houses.rent.enabled') || config('game-houses.rent.premium_required')))
        <livewire:public.game-house.house-rent-panel :house-id="$house->id" />
    @endif
    @if ($stale)
        <p role="status" class="rounded border border-amber-500/30 bg-amber-950/30 p-4 text-sm text-amber-200">
            {{ __('House information may be outdated. Last checked: :date UTC.', ['date' => $house->observed_at->utc()->format('Y-m-d H:i')]) }}
        </p>
    @endif
    @include('livewire.public.game-house.house-auction-panel')
</section>
