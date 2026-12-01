<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Security'),
        'title' => __('Change Password'),
    ])

    <livewire:public.auth.password-change-form />
</section>
