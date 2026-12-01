@php
    /** @var string $linkMessage */
@endphp

<div class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Support'),
        'title' => __('Support Thread Link Unavailable'),
        'description' => $linkMessage,
    ])

    <p class="text-sm leading-6 text-laac-body">
        {{ __('Please use the most recent link sent by support or submit a new support request.') }}
    </p>

    <a
        class="laac-link inline-flex rounded border border-laac-accent-strong px-4 py-2 text-sm font-semibold
            transition hover:bg-laac-accent-strong hover:text-laac-on-accent"
        href="{{ public_route('support.index') }}"
    >
        {{ __('Back to support') }}
    </a>
</div>
