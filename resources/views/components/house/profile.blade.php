@props(['house', 'presentation', 'owner' => null, 'headingLevel' => 1])

<header {{ $attributes->class('rounded-lg border border-amber-500/25 bg-linear-to-br from-stone-800 via-stone-900 to-stone-950 p-4 sm:p-6') }}>
    <p class="text-xs font-semibold tracking-widest text-amber-300 uppercase">{{ $presentation->getType($house) }}</p>
    @if ($headingLevel === 1)
        <h1 class="mt-2 text-2xl font-bold wrap-anywhere text-stone-50">{{ $house->name }}</h1>
    @else
        <h2 class="mt-2 text-2xl font-bold wrap-anywhere text-stone-50">{{ $house->name }}</h2>
    @endif
    <p class="mt-2 text-stone-300">{{ $presentation->getTown($house) }} · {{ $presentation->getState($house) }}</p>
    @if ($house->owner_id !== null)
        <p class="mt-3 text-sm text-stone-300">{{ __('Owner') }}:
            @if ($owner !== null)
                <a class="font-semibold text-amber-200 hover:text-amber-100" href="{{ $owner['url'] }}">{{ $owner['name'] }}</a>
                @if (isset($owner['leader']))
                    <span>({{ __('Leader') }}:
                        <a class="font-semibold text-amber-200 hover:text-amber-100"
                            href="{{ $owner['leader']['url'] }}">{{ $owner['leader']['name'] }}</a>)</span>
                @endif
            @else
                {{ __('Unavailable') }}
            @endif
        </p>
    @endif
    <dl class="mt-5 grid grid-cols-2 gap-4 text-sm sm:grid-cols-3">
        @foreach ([__('Size') => number_format($house->size).' sqm', __('Beds') => $house->beds,
            __('Base purchase price') => $presentation->getPurchasePrice($house)] as $label => $value)
            <div class="min-w-0">
                <dt class="text-stone-400">{{ $label }}</dt>
                <dd class="mt-1 font-semibold wrap-anywhere text-stone-100">{{ $value }}</dd>
            </div>
        @endforeach
        @php($rentPerSqm = $presentation->calculateRentPerSqm($house))
        <div class="min-w-0">
            <dt class="text-stone-400">{{ __('Rent') }}</dt>
            <dd class="mt-1 font-semibold wrap-anywhere text-stone-100">
                {{ number_format($house->getEffectiveRent()) }} {{ __('gold') }}
                @if ($rentPerSqm !== null)
                    <span class="text-xs font-normal text-stone-400">({{ __(':amount gold/sqm', [
                        'amount' => \Illuminate\Support\Number::format($rentPerSqm, maxPrecision: 2),
                    ]) }})</span>
                @endif
            </dd>
        </div>
    </dl>
</header>
