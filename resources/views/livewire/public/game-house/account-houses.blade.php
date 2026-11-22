<section x-data x-on:visibilitychange.document="if (!document.hidden) $wire.$refresh()"
    class="min-w-0 space-y-3 rounded border border-stone-700 bg-stone-900/80 p-4">
    <h2 class="text-sm font-semibold tracking-wide text-amber-300 uppercase">{{ __('My houses') }}</h2>
    <ul class="space-y-2 text-sm">
        @forelse ($houses as $house)
            <li class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="min-w-0 wrap-anywhere">
                        <a class="font-semibold text-amber-200 hover:text-amber-100"
                            href="{{ public_route('houses.show', ['houseId' => $house->id]) }}">{{ $house->name }}</a>
                        @if ($house->owner_character_url)
                            <span class="font-semibold text-stone-100">(<a class="hover:text-amber-300"
                                href="{{ $house->owner_character_url }}">{{ $house->owner_character_name }}</a>)</span>
                        @else
                            <span class="font-semibold text-stone-100">({{ $house->owner_character_name }})</span>
                        @endif
                    </span>
                    <span class="text-stone-400">· {{ number_format($house->size) }} sqm</span>
                    @if ($house->activeAuction?->market === 'resale' && in_array($house->activeAuction->state, ['open', 'settling'], true))
                        <span class="rounded-full border border-amber-500/30 bg-amber-950/30 px-2 py-0.5 text-xs text-amber-200">
                            {{ __('Sale in progress') }}
                        </span>
                    @endif
                </div>
                @if (config('game-houses.mode') === 'read_write' && $house->ownership_revision !== null && !$house->market_held)
                    <a class="ml-auto inline-flex min-h-11 items-center text-amber-300 hover:text-amber-100"
                        href="{{ public_route('houses.show', ['houseId' => $house->id]) }}#house-sale-actions">{{ __('Manage house sale') }}</a>
                @endif
            </li>
        @empty
            <li class="text-stone-400">{{ __('No houses found.') }}</li>
        @endforelse
    </ul>
</section>
