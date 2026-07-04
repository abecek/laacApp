<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Agreement Preferences',
        'description' => 'Review required account agreements and manage optional consent preferences.',
    ])

    <livewire:public.account.agreement-preference-form />
</section>
