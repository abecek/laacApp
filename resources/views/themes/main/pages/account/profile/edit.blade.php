<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Account Profile',
        'description' => 'Update public profile metadata without changing account identity fields.',
    ])

    <livewire:public.account.profile-form />

    @include('themes.main.partials.content.back-link', ['url' => route('account.dashboard')])
</section>
