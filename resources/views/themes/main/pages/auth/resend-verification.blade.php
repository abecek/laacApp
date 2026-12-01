<div class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Resend Activation Link'),
        'description' => __('Request a new activation link for a pending account.'),
    ])

    <livewire:public.auth.email-verification-resend-form />
</div>
