<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Recovery'),
        'title' => __('Reset Two-Factor Authentication'),
        'description' => __('Use your RK1 recovery key if you lost both your authenticator and all 2FA recovery codes.'),
    ])
    <livewire:public.auth.two-factor-recovery-form />
    @include(public_theme_view('partials.content.back-link'), ['url' => public_route('login.show')])
</section>
