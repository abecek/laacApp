@php
    /** @var \App\Application\Content\Data\PublicPostData $post */
    /** @var string $url */
    /** @var string $fallbackExcerpt */
@endphp

<article class="rounded border border-laac-border p-4 transition hover:border-laac-border-strong">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <h3 class="font-semibold text-laac-text">
            <a class="transition hover:text-laac-accent" href="{{ $url }}">
                {{ $post->title }}
            </a>
        </h3>

        @include(public_theme_view('partials.content.meta'), ['post' => $post, 'attributes' => new Illuminate\View\ComponentAttributeBag(['class' => 'sm:justify-end'])])
    </div>

    <p class="mt-3 text-sm leading-6 text-laac-muted">
        {{ $post->excerpt ?: $fallbackExcerpt }}
    </p>
</article>
