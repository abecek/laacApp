<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account Security',
        'title' => 'Change Email',
        'description' => 'Confirm a new mailbox before it replaces your current account email.',
    ])

    <livewire:public.account.email-change-form />
</section>
