<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Account Security'),
        'title' => __('Two-Factor Authentication'),
        'description' => __('Configure an authenticator app and recovery codes for your LAAC portal account.'),
    ])

    <livewire:public.account.public-two-factor-manager />

    @include('themes.main.partials.content.back-link', [
        'url' => public_route('account.security'),
    ])
</section>
