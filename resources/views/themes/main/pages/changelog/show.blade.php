@php
    /** @var \App\Application\Content\Data\PublicPostDetailData $post */
    /** @var string $backUrl */
@endphp

<article>
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Changelog',
        'title' => $post->title,
        'description' => null,
    ])

    @include('themes.main.partials.content.meta', ['post' => $post, 'attributes' => new Illuminate\View\ComponentAttributeBag(['class' => 'mt-3'])])

    @if ($post->excerpt !== null)
        <p class="mt-5 rounded border border-stone-700 p-4 text-sm leading-6 text-stone-300">{{ $post->excerpt }}</p>
    @endif

    @include('themes.main.partials.content.body', [
        'body' => $post->body,
        'bodyFormat' => $post->localization->bodyFormat,
        'emptyMessage' => 'No body content has been prepared for this changelog entry yet.',
    ])

    @include('themes.main.partials.content.back-link', ['url' => $backUrl])
</article>
