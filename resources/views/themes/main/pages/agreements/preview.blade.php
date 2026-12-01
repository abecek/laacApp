<article>
    <div class="mb-5 rounded border border-laac-accent-border/60 bg-laac-accent-surface/30 p-4 text-sm text-laac-accent-text">
        <strong>Agreement preview:</strong> this short-lived page is not public and cannot be accepted.
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($previewLocales as $locale => $previewLocale)
                <a
                    @class([
                        'rounded border px-3 py-1',
                        'border-laac-accent text-laac-accent-text' => $locale === $activePreviewLocale,
                        'border-laac-border-strong text-laac-body' => $locale !== $activePreviewLocale,
                    ])
                    href="{{ $previewLocale['url'] }}"
                >{{ $previewLocale['label'] }}</a>
            @endforeach
        </div>
    </div>

    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Agreement preview',
        'title' => $translation->title,
        'description' => 'Version '.$version->version,
    ])

    @include(public_theme_view('partials.content.body'), [
        'body' => $translation->body,
        'bodyFormat' => $translation->body_format,
        'emptyMessage' => 'No agreement body has been prepared.',
    ])
</article>
