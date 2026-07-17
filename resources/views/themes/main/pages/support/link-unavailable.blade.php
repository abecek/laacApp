@php
    /** @var string $linkMessage */
@endphp

<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Support',
        'title' => 'Support Thread Link Unavailable',
        'description' => $linkMessage,
    ])

    <p class="text-sm leading-6 text-stone-300">
        Please use the most recent link sent by support or submit a new support request.
    </p>

    <a
        class="inline-flex rounded border border-amber-400 px-4 py-2 text-sm font-semibold text-amber-300
            transition hover:bg-amber-400 hover:text-stone-950"
        href="{{ public_route('support.index') }}"
    >
        Back to support
    </a>
</div>
