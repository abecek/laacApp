@props(['card', 'showDetailsLink' => true])

<article class="min-w-0 overflow-hidden rounded-lg border border-laac-border bg-laac-canvas/35"
    aria-label="{{ $card->one['name'] }} — {{ $card->two['name'] }}">
    @if ($card->state === 'ended')
        <p @class(['border-b px-4 py-3 text-sm font-semibold wrap-anywhere',
            'border-laac-accent-border/30 bg-laac-accent-surface/35 text-laac-accent-text' => in_array($card->outcome, ['one', 'two']),
            'border-laac-border/60 bg-laac-raised/30 text-laac-strong' => !in_array($card->outcome, ['one', 'two'])])>
            @if (in_array($card->outcome, ['one', 'two']))
                <svg class="mr-1 inline-block size-5 text-laac-accent" aria-hidden="true" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.7">
                    <path d="M8 3h8v5a4 4 0 0 1-8 0V3Zm4 9v6m-4 3h8M8 5H4v2a4 4 0 0 0 4 4m8-6h4v2a4 4 0 0 1-4 4" />
                </svg>
                {{ __('Winner: :guild', ['guild' => $card->{$card->outcome}['name']]) }}
            @else
                {{ __(['draw' => 'Draw', 'unresolved' => 'Unresolved'][$card->outcome] ?? 'Result unavailable') }}
            @endif
        </p>
    @endif
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-laac-border/60 px-4 py-3">
        <span @class(['inline-flex items-center gap-2 rounded border px-2.5 py-1 text-xs font-semibold',
            'border-laac-war-active-border/40 bg-laac-war-active-surface/40 text-laac-war-active-text' => $card->state === 'active',
            'border-laac-border-strong bg-laac-raised/70 text-laac-strong' => $card->state !== 'active'])>
            <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
            {{ __(['active' => 'In progress', 'ended' => 'Finished', 'pending' => 'Pending'][$card->state]
                ?? 'Status unavailable') }}
        </span>
        @if ($card->fragLimit !== null)
            <span class="text-xs text-laac-muted">{{ __('Frag limit') }}:
                <strong class="text-laac-strong tabular-nums">{{ $card->fragLimit }}</strong>
            </span>
        @endif
    </header>
    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 px-3 py-5 sm:gap-5 sm:px-5">
        @foreach (['one', 'two'] as $side)
            @php($participant = $card->$side)
            @if ($side === 'two')
                <div class="text-center">
                    <p class="mb-2 max-w-24 text-[10px] font-semibold uppercase tracking-wide text-laac-muted sm:max-w-none sm:text-xs">
                        {{ __($card->state === 'active' ? 'Current score' : 'Recorded score') }}
                    </p>
                    <p class="whitespace-nowrap text-3xl font-bold text-laac-text tabular-nums sm:text-4xl"
                        aria-label="{{ __('Score :one to :two', ['one' => $card->one['kills'], 'two' => $card->two['kills']]) }}">
                        {{ $card->one['kills'] }}<span class="mx-1 text-laac-dim">:</span>{{ $card->two['kills'] }}
                    </p>
                </div>
            @endif
            <div class="min-w-0 text-center">
                <p class="mb-2 text-[10px] font-semibold uppercase tracking-wide text-laac-muted sm:text-xs">
                    {{ __($side === 'one' ? 'Aggressor' : 'Defender') }}
                </p>
                @if ($participant['url'])
                    <a href="{{ $participant['url'] }}" class="block text-sm font-bold wrap-anywhere text-laac-accent-text
                        hover:text-laac-accent-heading focus-visible:outline-2 focus-visible:outline-laac-accent sm:text-lg">
                        {{ $participant['name'] }}
                    </a>
                @else
                    <p class="text-sm font-bold wrap-anywhere text-laac-strong sm:text-lg">{{ $participant['name'] }}</p>
                @endif
                <p class="mt-2 text-xs leading-relaxed text-laac-muted">
                    {{ __('Kills') }}: <span class="text-laac-strong tabular-nums">{{ $participant['kills'] }}</span>
                    <span class="block sm:inline">{{ __('Deaths') }}:
                        <span class="text-laac-strong tabular-nums">{{ $participant['deaths'] }}</span>
                    </span>
                    <span class="block">
                        <abbr class="no-underline" title="{{ __('Kill/death ratio. Undefined when deaths are zero.') }}">K/D</abbr>:
                        <span class="text-laac-strong tabular-nums">{{ $participant['ratio'] }}</span>
                    </span>
                </p>
            </div>
        @endforeach
    </div>
    <footer class="flex flex-col gap-3 border-t border-laac-border/60 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="space-y-1 text-xs text-laac-muted">
            @if ($card->startedAt > 0)
                <p>{{ __('Started') }}: {{ gmdate('Y-m-d H:i', $card->startedAt) }} UTC</p>
            @endif
            @if ($card->endedAt > 0)
                <p>{{ __('Ended') }}: {{ gmdate('Y-m-d H:i', $card->endedAt) }} UTC</p>
            @endif
        </div>
        @if ($showDetailsLink)
            <a href="{{ public_route('guilds.war', ['warId' => $card->id]) }}"
                class="inline-flex min-h-11 shrink-0 items-center justify-center rounded border border-laac-accent-border/50
                    bg-laac-accent-surface/30 px-4 py-2 text-sm font-semibold text-laac-accent-text hover:border-laac-accent
                    focus-visible:outline-2 focus-visible:outline-laac-accent">
                {{ __('View war') }} <span class="ml-2" aria-hidden="true">→</span>
            </a>
        @endif
    </footer>
</article>
