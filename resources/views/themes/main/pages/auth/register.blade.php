<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Create Account',
    ])

    <p class="text-sm text-stone-300">
        Already created an account, but did not receive the confirmation email?
        <a class="text-amber-300 underline hover:text-amber-200" href="{{ public_route('verification.resend.show') }}">
            Click here to request a new activation link.
        </a>
    </p>

    <p class="text-sm text-stone-300">
        Already have an active account?
        <a class="text-amber-300 underline hover:text-amber-200" href="{{ public_route('login.show') }}">
            Login here.
        </a>
    </p>

    <livewire:public.auth.registration-form />
</div>
