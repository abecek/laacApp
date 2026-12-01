<section class="min-w-0 space-y-6">
    <x-house.profile :$house :$presentation :$owner />
    @if (auth()->check() && config('game-houses.mode') === 'read_write'
        && (config('game-houses.rent.enabled') || config('game-houses.rent.premium_required')))
        <livewire:public.game-house.house-rent-panel :house-id="$house->id" />
    @endif
    @if ($stale)
        <p role="status" class="laac-feedback laac-state-warning text-sm">
            {{ __('House information may be outdated. Last checked: :date UTC.', ['date' => $house->observed_at->utc()->format('Y-m-d H:i')]) }}
        </p>
    @endif
    @include('livewire.public.game-house.house-auction-panel')
</section>
