<article>
    <div class="mb-5 rounded border border-amber-500/60 bg-amber-950/30 p-4 text-sm text-amber-200">
        <strong>Agreement preview:</strong> this short-lived page is not public and cannot be accepted.
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($previewLocales as $locale => $previewLocale)
                <a
                    @class([
                        'rounded border px-3 py-1',
                        'border-amber-300 text-amber-200' => $locale === $activePreviewLocale,
                        'border-stone-600 text-stone-300' => $locale !== $activePreviewLocale,
                    ])
                    href="{{ $previewLocale['url'] }}"
                >{{ $previewLocale['label'] }}</a>
            @endforeach
        </div>
    </div>

    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Agreement preview',
        'title' => $translation->title,
        'description' => 'Version '.$version->version,
    ])

    @include('themes.main.partials.content.body', [
        'body' => $translation->body,
        'bodyFormat' => $translation->body_format,
        'emptyMessage' => 'No agreement body has been prepared.',
    ])
</article>
