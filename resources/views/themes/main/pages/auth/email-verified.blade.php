<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Email Verified',
        'description' => 'Your account email has been verified and the account is now active.',
    ])

    @if (($gameAccountActivationPending ?? false) === true)
        <div class="rounded border border-amber-700 bg-amber-950/30 p-4 text-sm text-amber-100">
            Your email is verified, but the game database is currently unavailable. Your reserved game account remains
            locked. Sign in to LAAC and retry activation from Account Security when the connection is restored.
        </div>
    @endif

    <a class="inline-flex rounded border border-amber-400 px-4 py-2 text-sm font-semibold text-amber-300
        transition hover:bg-amber-400 hover:text-stone-950"
        href="{{ public_route('login.show') }}"
    >
        Go to Login
    </a>
</div>
