@php
    $value = $getState();
    $url = $getUrl($value) ?? $getUrl();
@endphp

<div class="flex items-center gap-2 px-3 py-4"
    x-data="{ copied: false, failed: false, value: @js($getCopyableState($value)) }">
    @if (filled($value))
        @if ($url)
            <a href="{{ $url }}" class="font-mono text-xs text-primary-600 hover:underline dark:text-primary-400"
                @if ($shouldOpenUrlInNewTab()) target="_blank" rel="noopener noreferrer" @endif>
                {{ $formatState($value) }}
            </a>
        @else
            <span class="font-mono text-xs">{{ $formatState($value) }}</span>
        @endif
        <x-filament::icon-button icon="heroicon-o-clipboard-document" label="Copy identifier"
            x-on:click.prevent.stop="copied = false; failed = false;
                if (window.navigator.clipboard) {
                    window.navigator.clipboard.writeText(value).then(() => {
                        copied = true; setTimeout(() => copied = false, 2000);
                    }).catch(() => failed = true);
                } else { failed = true; }" />
        <span x-cloak x-show="copied" role="status" class="text-xs">Copied</span>
        <span x-cloak x-show="failed" role="alert" class="text-xs">Copy failed</span>
    @else
        <span>—</span>
    @endif
</div>
