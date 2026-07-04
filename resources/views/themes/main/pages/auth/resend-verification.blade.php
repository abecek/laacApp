<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Resend Activation Link',
        'description' => 'Request a new activation link for a pending account.',
    ])

    <livewire:public.auth.email-verification-resend-form />
</div>
