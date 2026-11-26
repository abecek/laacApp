@php
    /** @var \App\Application\Content\Data\PublicPostDetailData $post */
    /** @var array<string, array{label: string, url: string}> $previewLocales */
    /** @var string $activePreviewLocale */
@endphp

<article>
    <div class="mb-5 rounded border border-amber-500/60 bg-amber-950/30 p-4 text-sm text-amber-200">
        <strong>CMS preview:</strong> this short-lived page is not public and is never indexable.
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($previewLocales as $locale => $previewLocale)
                <a
                    @class([
                        'rounded border px-3 py-1',
                        'border-amber-300 text-amber-200' => $locale === $activePreviewLocale,
                        'border-stone-600 text-stone-300 hover:border-amber-400' => $locale !== $activePreviewLocale,
                    ])
                    href="{{ $previewLocale['url'] }}"
                >
                    {{ $previewLocale['label'] }}
                </a>
            @endforeach
        </div>
    </div>

    @include('themes.main.partials.content.section-header', [
        'eyebrow' => ucfirst($post->type->value).' preview',
        'title' => $post->title,
        'description' => null,
    ])

    @include('themes.main.partials.content.meta', [
        'post' => $post,
        'attributes' => new Illuminate\View\ComponentAttributeBag(['class' => 'mt-3']),
    ])

    @if ($post->excerpt !== null)
        <p class="mt-5 rounded border border-stone-700 p-4 text-sm leading-6 text-stone-300">{{ $post->excerpt }}</p>
    @endif

    @if ($downloadsLayout ?? null)
        @include('themes.main.partials.content.downloads-layout')
    @else
        @include('themes.main.partials.content.body', [
        'body' => $post->body,
        'bodyFormat' => $post->localization->bodyFormat,
        'emptyMessage' => 'No body content has been prepared yet.',
        ])
    @endif
</article>
