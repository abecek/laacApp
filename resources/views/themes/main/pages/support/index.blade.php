<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Support'),
        'title' => __('Support'),
        'description' => __('Create a support ticket for account issues, verification help, or general assistance.'),
    ])

    <div class="laac-panel space-y-4 text-sm leading-7 text-laac-body">
        <p>
            {{ __('Describe your issue and provide a contact email so our support team can reply.') }}
        </p>
    </div>

    <livewire:public.support.support-ticket-form />
</section>
