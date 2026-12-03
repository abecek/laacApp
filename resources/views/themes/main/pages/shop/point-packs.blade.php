@use(App\Application\ItemShop\ViewModels\PointPaymentPrice)
@use(Illuminate\Support\Str)

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Item Shop'),
        'title' => __('Buy :currency', ['currency' => Str::ucfirst($currencyName)]),
        'description' => null,
    ])

    @if (collect($gateways)->contains(fn ($gateway) => $gateway->getMode() === 'sandbox'))
        <p role="status" class="laac-panel p-4 text-sm">
            {{ __('Payments in Sandbox mode are simulations.') }}
        </p>
    @endif
    @if ($errors->any())
        <p role="alert" class="laac-feedback laac-state-danger p-4">{{ $errors->first() }}</p>
    @endif

    <ul class="grid gap-3 md:grid-cols-2">
        @forelse ($packs as $checkoutPack)
            @php
                $pack = $checkoutPack['offer'];
            @endphp
            <li class="laac-panel flex flex-col gap-3 p-4">
                <h2 class="wrap-anywhere text-lg font-semibold text-laac-heading">{{ $pack->name }}</h2>
                <p class="font-semibold tabular-nums">{{ number_format($pack->points) }} {{ $currencyName }}</p>
                @if (filled($pack->description))
                    <p class="whitespace-pre-line wrap-anywhere text-sm text-laac-muted">{{ $pack->description }}</p>
                @endif
                <div class="mt-auto flex flex-wrap items-center justify-between gap-2">
                    <span class="font-semibold tabular-nums">
                        {{ PointPaymentPrice::format($pack->amount, $pack->currency) }}
                    </span>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($checkoutPack['gateways'] as $gateway)
                            @php
                                $mode = $gateway->getMode();
                                $sameQuote = old('pack_id') === (string) $pack->id
                                    && old('gateway') === $gateway->getKey() && old('mode') === $mode
                                    && old('amount') === (string) $pack->amount
                                    && old('points') === (string) $pack->points && old('currency') === $pack->currency;
                                $priorKey = $sameQuote ? old('checkout_key') : null;
                            @endphp
                            <form method="POST" action="{{ public_route('shop.points.checkout', ['pack' => $pack->id]) }}">
                                @csrf
                                <input type="hidden" name="checkout_key"
                                    value="{{ is_string($priorKey) && Str::isUuid($priorKey) ? $priorKey : Str::uuid() }}">
                                <input type="hidden" name="pack_id" value="{{ $pack->id }}">
                                <input type="hidden" name="amount" value="{{ $pack->amount }}">
                                <input type="hidden" name="currency" value="{{ $pack->currency }}">
                                <input type="hidden" name="points" value="{{ $pack->points }}">
                                <input type="hidden" name="gateway" value="{{ $gateway->getKey() }}">
                                <input type="hidden" name="mode" value="{{ $mode }}">
                                <button class="laac-button" type="submit">
                                    {{ __('Continue to :gateway', ['gateway' => $gateway->getLabel()]) }}
                                    @if ($mode === 'sandbox' && count($gateways) > 1)
                                        <span class="laac-badge">{{ __('Sandbox') }}</span>
                                    @endif
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>
            </li>
        @empty
            <li class="laac-panel p-4 md:col-span-2">{{ __('No point packs are available.') }}</li>
        @endforelse
    </ul>

    @include(public_theme_view('partials.content.back-link'), ['url' => $backUrl])
</section>
