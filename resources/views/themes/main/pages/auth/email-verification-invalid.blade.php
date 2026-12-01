@php
    /** @var string $verificationMessage */
@endphp

<div class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Account',
        'title' => 'Activation Link Problem',
        'description' => $verificationMessage,
    ])

    <a class="inline-flex rounded border border-laac-accent-strong px-4 py-2 text-sm font-semibold text-laac-accent
        transition hover:bg-laac-accent-strong hover:text-laac-on-accent"
        href="{{ public_route('verification.resend.show') }}"
    >
        Request New Link
    </a>
</div>
