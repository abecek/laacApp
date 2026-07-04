<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Account Profile',
        'description' => 'Update public profile metadata without changing account identity fields.',
    ])

    <livewire:public.account.profile-form />
</section>
