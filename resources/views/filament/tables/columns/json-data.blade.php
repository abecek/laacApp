@php
    $json = $getState();
    $preview = \Illuminate\Support\Str::limit($json, 25);
@endphp

<div class="flex items-center gap-2 px-3 py-4" x-data="{ copied: false, failed: false, value: @js($json) }">
    <span class="max-w-44 truncate font-mono text-xs">{{ $preview }}</span>
    <x-filament::icon-button icon="heroicon-o-clipboard-document" label="Copy data"
        x-on:click.stop="copied = false; failed = false;
            if (window.navigator.clipboard) {
                window.navigator.clipboard.writeText(value).then(() => {
                    copied = true; setTimeout(() => copied = false, 2000);
                }).catch(() => failed = true);
            } else { failed = true; }" />
    <span x-cloak x-show="copied" role="status" class="text-xs">Copied</span>
    <span x-cloak x-show="failed" role="alert" class="text-xs">Copy failed</span>
</div>
