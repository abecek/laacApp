<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Create Account',
        'description' => 'Create a public account. Email activation and game account provisioning will be completed '
            . 'in later milestones.',
    ])

    <livewire:public.auth.registration-form />
</div>
