<div class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Create Account'),
    ])

    <p class="text-sm text-laac-body">
        {{ __('Already created an account, but did not receive the confirmation email?') }}
        <a class="laac-link underline" href="{{ public_route('verification.resend.show') }}">
            {{ __('Click here to request a new activation link.') }}
        </a>
    </p>

    <p class="text-sm text-laac-body">
        {{ __('Already have an active account?') }}
        <a class="laac-link underline" href="{{ public_route('login.show') }}">
            {{ __('Login here.') }}
        </a>
    </p>

    <livewire:public.auth.registration-form />
</div>
