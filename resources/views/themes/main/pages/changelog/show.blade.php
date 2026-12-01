@php
    /** @var \App\Application\Content\Data\PublicPostDetailData $post */
    /** @var string $backUrl */
@endphp

<article>
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Changelog',
        'title' => $post->title,
        'description' => null,
    ])

    @include(public_theme_view('partials.content.meta'), ['post' => $post, 'attributes' => new Illuminate\View\ComponentAttributeBag(['class' => 'mt-3'])])

    @if ($post->excerpt !== null)
        <p class="mt-5 rounded border border-laac-border p-4 text-sm leading-6 text-laac-body">{{ $post->excerpt }}</p>
    @endif

    @include(public_theme_view('partials.content.body'), [
        'body' => $post->body,
        'bodyFormat' => $post->localization->bodyFormat,
        'emptyMessage' => 'No body content has been prepared for this changelog entry yet.',
    ])

    @include(public_theme_view('partials.content.back-link'), ['url' => $backUrl])
</article>
