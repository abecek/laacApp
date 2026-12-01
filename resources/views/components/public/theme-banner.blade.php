@props(['theme'])

@php($banner = app(\App\Application\Theme\PublicThemeBranding::class)->banner())

@if ($banner !== null || app(\App\Application\Theme\ResolveThemeView::class)->activeTheme() === $theme)

    <div
        @class(['laac-theme-banner', 'laac-theme-banner-default' => $banner === null])
        @if ($banner !== null)
            style="--laac-theme-banner-ratio: {{ $banner['width'] }} / {{ $banner['height'] }}"
        @endif
        aria-hidden="true"
    >
        @if ($banner !== null)
            <img src="{{ $banner['url'] }}" alt="" width="{{ $banner['width'] }}" height="{{ $banner['height'] }}" decoding="async">
        @endif
    </div>
@endif
