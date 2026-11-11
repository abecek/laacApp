@props(['guild' => null, 'character' => null])

<span class="inline-flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
    @if ($guild && $guild->source_missing_at === null && $guild->deleted_at === null)
        <a class="font-semibold wrap-anywhere text-amber-200 hover:text-amber-100"
            href="{{ public_route('guilds.show', ['guildId' => $guild->id]) }}">{{ $guild->name }}</a>
    @elseif ($guild)
        <span class="font-semibold wrap-anywhere text-stone-200">{{ $guild->name }}</span>
    @else
        <span>{{ __('Unavailable') }}</span>
    @endif
    <span aria-hidden="true">·</span>
    @if ($character && $character['url'])
        <a class="font-semibold wrap-anywhere text-amber-200 hover:text-amber-100"
            href="{{ $character['url'] }}">{{ $character['name'] }}</a>
    @else
        <span class="wrap-anywhere">{{ $character['name'] ?? __('Character unavailable') }}</span>
    @endif
</span>
