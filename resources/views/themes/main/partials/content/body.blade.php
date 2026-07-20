@php
    /** @var string|null $body */
    /** @var \App\Domain\Content\ContentBodyFormat $bodyFormat */
    /** @var string $emptyMessage */
@endphp

@if ($body !== null && $body !== '')
    <div @isset($id) id="{{ $id }}" @endisset @class([
        'mt-6 rounded border border-stone-800 bg-stone-950/30 p-4 text-sm leading-7 text-stone-300',
        'whitespace-pre-line' => $bodyFormat === \App\Domain\Content\ContentBodyFormat::PlainText,
        'laac-rich-content' => $bodyFormat === \App\Domain\Content\ContentBodyFormat::Html,
    ])>
        {!! app(\App\Application\Content\ContentBodyRenderer::class)->render($body, $bodyFormat) !!}
    </div>
@else
    <p class="mt-6 text-sm leading-6 text-stone-500">{{ $emptyMessage }}</p>
@endif
