<section class="min-w-0 space-y-6">
    <x-house.profile :$house :$presentation :$owner />
    <livewire:public.game-house.house-auction-panel :house-id="$house->id" />
    @if ($stale)
        <p role="status" class="rounded border border-amber-500/30 bg-amber-950/30 p-4 text-sm text-amber-200">
            {{ __('House information may be outdated. Last checked: :date UTC.', ['date' => $house->observed_at->utc()->format('Y-m-d H:i')]) }}
        </p>
    @endif
    @include('themes.main.partials.content.back-link', [
        'url' => $backUrl,
        'wrapperClass' => 'm-0',
    ])
</section>
