@use(App\Application\ItemShop\ViewModels\PointPaymentPrice)
@use(App\Application\ItemShop\ViewModels\PointPaymentPresentation)

@props(['payment', 'currency'])

@php($presentation = app(PointPaymentPresentation::class))

<li class="laac-panel space-y-3 p-4">
    <div class="flex flex-wrap justify-between gap-2">
        <p class="min-w-0 wrap-anywhere font-semibold text-laac-heading">{{ $payment->pack_name }}</p>
        <p class="font-semibold tabular-nums">{{ PointPaymentPrice::format($payment->amount, $payment->currency) }}</p>
    </div>
    <dl class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-laac-muted">
        <div>
            <dt class="font-medium text-laac-body">{{ __('Points') }}</dt>
            <dd>{{ number_format($payment->points) }} {{ $currency }}</dd>
        </div>
        <div>
            <dt class="font-medium text-laac-body">{{ __('Date') }}</dt>
            <dd><time datetime="{{ $payment->created_at->toAtomString() }}">
                {{ $payment->created_at->format('Y-m-d H:i') }} UTC
            </time></dd>
        </div>
        <div>
            <dt class="font-medium text-laac-body">{{ __('Payment status') }}</dt>
            <dd>
                {{ $presentation->getPublicStatusLabel($payment) }}
                @if ($payment->mode === 'sandbox')
                    <span class="laac-badge">{{ __('Sandbox') }}</span>
                    @if ($presentation->isSimulatedCredit($payment))
                        <span>{{ __('Test payment. Your shop balance is unchanged.') }}</span>
                    @endif
                @endif
            </dd>
        </div>
    </dl>
    <p class="wrap-anywhere text-xs text-laac-muted">
        {{ __('Payment ID') }} <span class="font-mono">{{ $payment->id }}</span>
    </p>
</li>
