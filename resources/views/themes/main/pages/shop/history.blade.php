@use(App\Application\ItemShop\ViewModels\ShopOrderStatus)

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'), 'title' => __('Purchase history'), 'description' => null,
    ])
    <x-public.shop-balance :balance="$pointBalance" :currency="$currencyName" :history-link="false" />
    @if (session('status'))
        <p role="status" class="laac-feedback laac-state-success p-4">{{ session('status') }}</p>
    @endif
    <ul class="grid gap-3">
        @forelse ($orders as $order)
            <li class="laac-panel p-4">
                <div class="flex flex-wrap justify-between gap-2">
                    <div class="space-y-1">
                        @foreach ($order->lines as $line)
                            <p class="font-semibold">{{ $line->quantity }} × {{ $line->name }}</p>
                        @endforeach
                        <p class="text-sm text-laac-muted">{{ $order->character_name ?? __('Game account') }}</p>
                    </div>
                    <div class="space-y-1 sm:text-right">
                        <p class="font-semibold">{{ number_format($order->points) }} {{ $currencyName }}</p>
                        <p class="text-sm text-laac-muted">{{ __($order->state->getLabel()) }}</p>
                    </div>
                </div>
                @php($declineMessage = ShopOrderStatus::getDeclineMessage($order))
                @if ($declineMessage !== null)
                    <p class="mt-2 text-sm text-laac-muted">{{ __($declineMessage) }}</p>
                @endif
                @php($deliveredAt = $order->state === \App\Domain\ItemShop\ShopOrderState::Delivered
                    ? $order->completed_at : null)
                <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm text-laac-muted">
                    @foreach ([['Bought at', $order->created_at], ['Delivered at', $deliveredAt]] as [$label, $date])
                        <div>
                            <dt class="font-medium text-laac-body">{{ __($label) }}</dt>
                            <dd>
                                @if ($date !== null)
                                    <time datetime="{{ $date->toAtomString() }}">
                                        {{ $date->format('Y-m-d H:i') }} UTC
                                    </time>
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-2 wrap-anywhere text-xs text-laac-muted">
                    {{ __('Order ID') }} <span class="font-mono">{{ $order->id }}</span>
                </p>
            </li>
        @empty
            <li class="laac-panel p-4">{{ __('You have no purchases yet.') }}</li>
        @endforelse
    </ul>
    {{ $orders->links(public_theme_view('pagination.simple')) }}
    @include(public_theme_view('partials.content.back-link'), [
        'url' => $backUrl,
    ])
</section>
