<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Security',
        'title' => 'Change Password',
        'description' => 'Request an email confirmation before your new password is applied.',
    ])

    <livewire:public.auth.password-change-form />
</section>
