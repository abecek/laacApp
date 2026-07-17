@php
    /** @var string $verificationMessage */
@endphp

<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Activation Link Problem',
        'description' => $verificationMessage,
    ])

    <a class="inline-flex rounded border border-amber-400 px-4 py-2 text-sm font-semibold text-amber-300
        transition hover:bg-amber-400 hover:text-stone-950"
        href="{{ public_route('verification.resend.show') }}"
    >
        Request New Link
    </a>
</div>
