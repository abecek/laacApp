<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Agreement Preferences'),
        'description' => __('Review required account agreements and manage optional consent preferences.'),
    ])

    <livewire:public.account.agreement-preference-form />
</section>
