<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Create Support Ticket'),
        'description' => __('Create an authenticated support ticket linked to your account.'),
    ])

    <livewire:public.support.support-ticket-form mode="account" />
</section>
