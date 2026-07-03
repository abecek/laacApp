@php
    /** @var \App\Application\Content\Data\PublicPostData $post */
    /** @var string $url */
    /** @var string $fallbackExcerpt */
@endphp

<article class="rounded border border-stone-700 p-4 transition hover:border-stone-600">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <h3 class="font-semibold text-stone-100">
            <a class="transition hover:text-amber-300" href="{{ $url }}">
                {{ $post->title }}
            </a>
        </h3>

        @include('themes.main.partials.content.meta', ['post' => $post, 'attributes' => new Illuminate\View\ComponentAttributeBag(['class' => 'sm:justify-end'])])
    </div>

    <p class="mt-3 text-sm leading-6 text-stone-400">
        {{ $post->excerpt ?: $fallbackExcerpt }}
    </p>
</article>
