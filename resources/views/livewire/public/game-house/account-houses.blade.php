<section class="min-w-0 space-y-3 rounded border border-stone-700 bg-stone-900/80 p-4">
    <h2 class="text-sm font-semibold tracking-wide text-amber-300 uppercase">{{ __('My houses') }}</h2>
    <ul class="space-y-2 text-sm">
        @forelse ($houses as $house)
            <li><a class="font-semibold text-amber-200 hover:text-amber-100" href="{{ public_route('houses.show', ['houseId' => $house->id]) }}">{{ $house->name }}</a>
                <span class="text-stone-400">· {{ number_format($house->size) }} sqm</span></li>
        @empty
            <li class="text-stone-400">{{ __('No houses found.') }}</li>
        @endforelse
    </ul>
</section>
