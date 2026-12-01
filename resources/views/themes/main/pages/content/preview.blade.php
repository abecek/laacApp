@php
    /** @var \App\Application\Content\Data\PublicPostDetailData $post */
    /** @var array<string, array{label: string, url: string}> $previewLocales */
    /** @var string $activePreviewLocale */
@endphp

<article>
    <div class="mb-5 rounded border border-laac-accent-border/60 bg-laac-accent-surface/30 p-4 text-sm text-laac-accent-text">
        <strong>CMS preview:</strong> this short-lived page is not public and is never indexable.
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($previewLocales as $locale => $previewLocale)
                <a
                    @class([
                        'rounded border px-3 py-1',
                        'border-laac-accent text-laac-accent-text' => $locale === $activePreviewLocale,
                        'border-laac-border-strong text-laac-body hover:border-laac-accent-strong' => $locale !== $activePreviewLocale,
                    ])
                    href="{{ $previewLocale['url'] }}"
                >
                    {{ $previewLocale['label'] }}
                </a>
            @endforeach
        </div>
    </div>

    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => ucfirst($post->type->value).' preview',
        'title' => $post->title,
        'description' => null,
    ])

    @include(public_theme_view('partials.content.meta'), [
        'post' => $post,
        'attributes' => new Illuminate\View\ComponentAttributeBag(['class' => 'mt-3']),
    ])

    @if ($post->excerpt !== null)
        <p class="mt-5 rounded border border-laac-border p-4 text-sm leading-6 text-laac-body">{{ $post->excerpt }}</p>
    @endif

    @if ($downloadsLayout ?? null)
        @include(public_theme_view('partials.content.downloads-layout'))
    @else
        @include(public_theme_view('partials.content.body'), [
        'body' => $post->body,
        'bodyFormat' => $post->localization->bodyFormat,
        'emptyMessage' => 'No body content has been prepared yet.',
        ])
    @endif
</article>
