@props(['balance', 'currency', 'historyLink' => true])

<section class="laac-panel flex flex-wrap items-center justify-between gap-4 p-4" aria-label="{{ __('Purchases') }}">
    <div>
        <h2 class="laac-section-label">{{ __('Available shop balance') }}</h2>
        <p class="text-2xl font-bold text-laac-heading tabular-nums">
            {{ number_format($balance['available']) }} {{ $currency }}
        </p>
        @if ($balance['reserved'] > 0)
            <p class="text-sm text-laac-muted">
                {{ __('Reserved for orders: :points', ['points' => number_format($balance['reserved'])]) }}
            </p>
        @endif
    </div>
    @if ($historyLink)
        <a class="laac-button laac-button--secondary" href="{{ public_route('account.purchases') }}">
            {{ __('Purchase history') }}
        </a>
    @endif
</section>
