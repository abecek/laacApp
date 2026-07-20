@php
    /** @var \App\Application\Content\Data\ContentBodyPreviewData $preview */
@endphp

<div class="relative">
    <div id="{{ $id }}" class="laac-rich-content rounded border border-stone-800 bg-stone-950/30 p-4 text-sm leading-7 text-stone-300">
        {{ $preview->html }}
    </div>

    @if ($preview->isTruncated)
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-x-px bottom-px h-16 rounded-b bg-gradient-to-t from-stone-950/95 to-transparent"
        ></div>
    @endif
</div>
