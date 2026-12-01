<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Security'),
        'title' => __('Change Email'),
        'description' => __('Confirm a new mailbox before it replaces your current account email.'),
    ])

    <livewire:public.account.email-change-form />
</section>
