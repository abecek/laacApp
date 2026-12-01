<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Account',
        'title' => 'Account Profile',
        'description' => 'Update public profile metadata without changing account identity fields.',
    ])

    <livewire:public.account.profile-form />
</section>
