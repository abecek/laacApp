@php
    /** @var \App\Application\Content\Data\ContentBodyPreviewData $preview */
@endphp

<div class="relative">
    <div id="{{ $id }}" class="laac-rich-content rounded border border-laac-border-soft bg-laac-canvas/30 p-4 text-sm leading-7 text-laac-body">
        {{ $preview->html }}
    </div>

    @if ($preview->isTruncated)
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-x-px bottom-px h-16 rounded-b bg-gradient-to-t from-laac-canvas/95 to-transparent"
        ></div>
    @endif
</div>
