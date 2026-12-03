@use(App\Domain\ItemShop\PointPaymentState)
@use(Illuminate\Support\Str)

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __(':currency purchases', ['currency' => Str::ucfirst($currencyName)]),
        'description' => null,
    ])

    @if ($payments->onFirstPage()
        && $selected?->state === PointPaymentState::Pending
        && $selected->provider_session_id !== null)
        <div class="laac-panel flex flex-wrap items-center justify-between gap-3 p-4" role="status">
            <p>{{ $leftCheckout
                ? __('You left checkout. Any completed payment will appear here after confirmation.')
                : __('Payment confirmation may take a moment.') }}</p>
            <a class="laac-button laac-button--secondary"
                href="{{ public_route('account.point-purchases', ['payment' => $selected->id]) }}">
                {{ __('Refresh payment status') }}
            </a>
        </div>
    @endif

    <ul class="grid gap-3">
        @forelse ($payments as $payment)
            <x-public.point-payment-card :payment="$payment" :currency="$currencyName" />
        @empty
            <li class="laac-panel p-4">{{ __('You have no point purchases yet.') }}</li>
        @endforelse
    </ul>

    {{ $payments->links(public_theme_view('pagination.simple')) }}
    @include(public_theme_view('partials.content.back-link'), ['url' => $backUrl])
</section>
