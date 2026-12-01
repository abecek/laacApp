<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Recovery'),
        'title' => __('Change Email With Recovery Key'),
        'description' => __('Use your recovery key to set a new account email address.'),
    ])

    <livewire:public.auth.recovery-key-email-change-form />
</section>
