<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Account Security',
        'title' => 'Change Email',
        'description' => 'Confirm a new mailbox before it replaces your current account email.',
    ])

    <livewire:public.account.email-change-form />

    @include(public_theme_view('partials.content.back-link'), [
        'url' => public_route('account.security'),
    ])
</section>
