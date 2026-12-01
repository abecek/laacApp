@php
    /** @var \App\Application\Content\Data\ContentBodyPreviewData $preview */
@endphp

<div class="relative">
    <div id="{{ $id }}" class="laac-rich-content laac-body-preview text-sm leading-7 text-laac-body">
        {{ $preview->html }}
    </div>

    @if ($preview->isTruncated)
        <div
            aria-hidden="true"
            class="laac-body-preview-fade pointer-events-none absolute inset-x-px bottom-px h-16 rounded-b
                bg-gradient-to-t from-laac-canvas/95 to-transparent"
        ></div>
    @endif
</div>
