<figure class="rounded border border-stone-700 bg-stone-900/80 p-4">
    <figcaption class="font-medium text-stone-200">{{ __('Players online — last 24 hours') }}</figcaption>
    @if ($points === [])
        <p class="mt-2 text-sm text-stone-400">{{ __('No online history yet.') }}</p>
    @else
        @php
            $peak = max(array_column($points, 'count'));
            $chartWidth = \App\Application\GameCharacter\PublicOnlineHistory::BUCKET_COUNT * 6;
        @endphp
        <p class="mt-1 text-sm text-stone-400">{{ __('15-minute averages (UTC)') }}</p>
        <div class="mt-3 flex gap-2">
            <div class="flex flex-col justify-between text-xs text-stone-400" aria-hidden="true">
                <span>{{ max(1, $peak) }}</span><span>0</span>
            </div>
            <svg
                class="h-28 min-w-0 flex-1 border-b border-l border-stone-600 text-amber-400"
                viewBox="0 0 {{ $chartWidth }} 100"
                preserveAspectRatio="none"
                role="img"
                aria-labelledby="online-chart-description"
            >
                <title id="online-chart-description">
                    {{ __('Players online — last 24 hours') }}.
                    {{ __('15-minute averages (UTC)') }}.
                    {{ __('Peak average: :count', ['count' => $peak]) }}
                </title>
                @foreach ($points as $point)
                    @php($height = max(2, 100 * $point['count'] / max(1, $peak)))
                    <rect x="{{ $point['slot'] * 6 }}" y="{{ 100 - $height }}"
                        width="5" height="{{ $height }}" fill="currentColor">
                        <title>{{ $point['time'] }} UTC — {{ $point['count'] }}</title>
                    </rect>
                @endforeach
            </svg>
        </div>
        <div class="mt-2 flex justify-between pl-4 text-xs text-stone-400" aria-hidden="true">
            <span>{{ __('24 hours ago') }}</span><span>{{ __('Now') }}</span>
        </div>
    @endif
</figure>
