<div class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Email Verified'),
        'description' => __('Your account email has been verified.'),
    ])

    @if (($gameAccountActivationPending ?? false) === true)
        <div class="rounded border border-laac-accent-border-muted bg-laac-accent-surface/30 p-4 text-sm text-laac-accent-heading">
            {{ __('Your email is verified, but the game database is currently unavailable. Your reserved game account remains locked. Sign in to LAAC and retry activation from Account Security when the connection is restored.') }}
        </div>
    @endif

    <a class="inline-flex rounded border border-laac-accent-strong px-4 py-2 text-sm font-semibold text-laac-accent
        transition hover:bg-laac-accent-strong hover:text-laac-on-accent"
        href="{{ public_route('login.show') }}"
    >
        {{ __('Go to Login') }}
    </a>
</div>
