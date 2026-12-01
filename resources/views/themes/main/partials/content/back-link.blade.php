@php
    /** @var string $url */
@endphp

<p class="{{ $wrapperClass ?? 'mt-8' }}">
    <a data-public-back-link class="laac-link text-sm font-medium"
        href="{{ $url }}">{{ __('Back') }}</a>
</p>
