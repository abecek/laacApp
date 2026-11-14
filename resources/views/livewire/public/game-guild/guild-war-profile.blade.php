<div class="min-w-0 space-y-5">
    <header class="space-y-3 rounded-lg border border-amber-500/25 bg-stone-950/40 p-5 text-center">
        <h2 class="text-xl font-semibold wrap-anywhere text-stone-100">
            {{ $war->data['name1'] }} — {{ $war->data['name2'] }}
        </h2>
        <p class="text-4xl font-bold text-amber-200 tabular-nums">{{ $score['one'] }} : {{ $score['two'] }}</p>
        <dl class="grid gap-3 text-sm text-stone-300 sm:grid-cols-2">
            @foreach (['one' => 'name1', 'two' => 'name2'] as $side => $name)
                <div><dt>{{ $war->data[$name] }}</dt><dd>
                    {{ __('Kills') }}: {{ $statistics[$side]['kills'] }} ·
                    {{ __('Deaths') }}: {{ $statistics[$side]['deaths'] }} ·
                    <abbr title="{{ __('Kill/death ratio. Undefined when deaths are zero.') }}">K/D</abbr>:
                    {{ $statistics[$side]['ratio'] }}
                </dd></div>
            @endforeach
        </dl>
        <p class="text-sm text-stone-300">{{ __($war->state) }}</p>
        @if ($score['outcome'] !== 'ongoing')
            <p class="text-sm text-stone-200">{{ __('Calculated result') }}:
                {{ match ($score['outcome']) {
                    'one' => $war->data['name1'], 'two' => $war->data['name2'],
                    'draw' => __('Draw'), 'unresolved' => __('Unresolved'), default => __('Not determined'),
                } }}</p>
        @endif
    </header>
    <p class="text-sm leading-6 text-stone-400">
        {{ __('Scores use available recorded war kills. Historical completeness and an official winner are not guaranteed.') }}
    </p>
    <ol class="divide-y divide-stone-700 rounded border border-stone-700">
        @forelse ($kills as $kill)
            <li class="grid gap-2 p-4 text-sm sm:grid-cols-[auto_1fr]">
                <time class="text-stone-400">{{ gmdate('Y-m-d H:i', (int) $kill->data['occurred_at']) }} UTC</time>
                <span class="wrap-anywhere text-stone-200">
                    <strong class="text-amber-200">{{ $kill->data['killer'] }}</strong>
                    → {{ $kill->data['target'] }}
                </span>
            </li>
        @empty
            <li class="p-4 text-stone-400">{{ __('No recorded war kills.') }}</li>
        @endforelse
    </ol>
    {{ $kills->onEachSide(1)->links() }}
    <a href="{{ public_route('guilds.wars') }}" class="inline-flex min-h-11 items-center text-sm font-medium
        text-amber-300 transition hover:text-amber-200">{{ __('Back') }}</a>
</div>
