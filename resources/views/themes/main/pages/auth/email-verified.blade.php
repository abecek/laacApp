<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Email Verified',
        'description' => 'Your account email has been verified and the account is now active.',
    ])

    <a class="inline-flex rounded border border-amber-400 px-4 py-2 text-sm font-semibold text-amber-300
        transition hover:bg-amber-400 hover:text-stone-950"
        href="{{ public_route('login.show') }}"
    >
        Go to Login
    </a>
</div>
