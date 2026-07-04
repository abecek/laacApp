<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Create Account',
        'description' => 'Create a public account. Email activation and game account provisioning will be completed '
            . 'in later milestones.',
    ])

    <p class="text-sm text-stone-300">
        Already created an account, but did not receive the confirmation email?
        <a class="text-amber-300 underline hover:text-amber-200" href="{{ route('verification.resend.show') }}">
            Click here to request a new activation link.
        </a>
    </p>

    <livewire:public.auth.registration-form />
</div>
