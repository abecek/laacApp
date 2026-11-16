@php
    /** @var string $url */
@endphp

<p class="{{ $wrapperClass ?? 'mt-8' }}">
    <a data-public-back-link class="text-sm font-medium text-amber-300 transition hover:text-amber-200"
        href="{{ $url }}">{{ __('Back') }}</a>
</p>
