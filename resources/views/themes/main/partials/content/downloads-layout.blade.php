<div class="@container space-y-5">
    @if ($downloadsLayout['before']->isNotEmpty())
        <div class="laac-rich-content text-sm leading-7">{{ $downloadsLayout['before'] }}</div>
    @endif

    @if ($downloadsLayout['items'] !== null)
        <div @class([
            'grid items-start gap-5 @min-[38rem]:grid-cols-[minmax(27rem,2.5fr)_minmax(0,1fr)]' =>
                $downloadsLayout['beside']->isNotEmpty() && $downloadsLayout['side'] === 'left',
            'grid items-start gap-5 @min-[38rem]:grid-cols-[minmax(0,1fr)_minmax(27rem,2.5fr)]' =>
                $downloadsLayout['beside']->isNotEmpty() && $downloadsLayout['side'] === 'right',
        ])>
            @if ($downloadsLayout['side'] === 'right' && $downloadsLayout['beside']->isNotEmpty())
                <div class="laac-rich-content min-w-0 text-sm leading-7">{{ $downloadsLayout['beside'] }}</div>
            @endif
            @include(public_theme_view('partials.content.downloads'), ['items' => $downloadsLayout['items']])
            @if ($downloadsLayout['side'] === 'left' && $downloadsLayout['beside']->isNotEmpty())
                <div class="laac-rich-content min-w-0 text-sm leading-7">{{ $downloadsLayout['beside'] }}</div>
            @endif
        </div>
    @elseif ($downloadsLayout['beside']->isNotEmpty())
        <div class="laac-rich-content text-sm leading-7">{{ $downloadsLayout['beside'] }}</div>
    @endif

    @if ($downloadsLayout['after']->isNotEmpty())
        <div class="laac-rich-content text-sm leading-7">{{ $downloadsLayout['after'] }}</div>
    @endif
</div>
