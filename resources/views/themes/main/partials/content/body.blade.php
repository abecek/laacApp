@php
    /** @var string|null $body */
    /** @var \App\Domain\Content\ContentBodyFormat $bodyFormat */
    /** @var string|null $emptyMessage */
@endphp

@if ($body !== null && $body !== '')
    <div @isset($id) id="{{ $id }}" @endisset @class([
        'mt-6 rounded border border-laac-border-soft bg-laac-canvas/30 p-4 text-sm leading-7 text-laac-body',
        'whitespace-pre-line' => $bodyFormat === \App\Domain\Content\ContentBodyFormat::PlainText,
        'laac-rich-content' => $bodyFormat === \App\Domain\Content\ContentBodyFormat::Html,
    ])>
        {!! app(\App\Application\Content\ContentBodyRenderer::class)->render($body, $bodyFormat) !!}
    </div>
@elseif (filled($emptyMessage ?? null))
    <p class="mt-6 text-sm leading-6 text-laac-dim">{{ $emptyMessage }}</p>
@endif
