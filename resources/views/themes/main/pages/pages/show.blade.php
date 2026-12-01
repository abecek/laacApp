@php
    /** @var \App\Application\Content\Data\PublicPostDetailData $page */
@endphp

<article class="space-y-6">
    <header>
        <h1 class="text-3xl font-bold text-laac-heading">{{ $page->title }}</h1>
    </header>
    @if ($downloadsLayout ?? null)
        @include(public_theme_view('partials.content.downloads-layout'))
    @else
        @include(public_theme_view('partials.content.body'), [
        'body' => $page->body,
        'bodyFormat' => $page->localization->bodyFormat,
        'emptyMessage' => 'No content has been prepared for this page yet.',
        ])
    @endif
</article>
