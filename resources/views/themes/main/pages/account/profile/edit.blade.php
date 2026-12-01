<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Account Profile'),
        'description' => __('Update public profile metadata without changing account identity fields.'),
    ])

    <livewire:public.account.profile-form />
</section>
