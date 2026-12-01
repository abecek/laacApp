<div class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Account',
        'title' => 'Create Account',
    ])

    <p class="text-sm text-laac-body">
        Already created an account, but did not receive the confirmation email?
        <a class="laac-link underline" href="{{ public_route('verification.resend.show') }}">
            Click here to request a new activation link.
        </a>
    </p>

    <p class="text-sm text-laac-body">
        Already have an active account?
        <a class="laac-link underline" href="{{ public_route('login.show') }}">
            Login here.
        </a>
    </p>

    <livewire:public.auth.registration-form />
</div>
