@php
    /** @var \App\Application\Content\Data\PublicPostDetailData $page */
@endphp

<article class="space-y-6">
    <header>
        <h1 class="text-3xl font-bold text-stone-100">{{ $page->title }}</h1>
    </header>
    @include('themes.main.partials.content.body', [
        'body' => $page->body,
        'bodyFormat' => $page->localization->bodyFormat,
        'emptyMessage' => 'No content has been prepared for this page yet.',
    ])
</article>
