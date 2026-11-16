<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Support'),
        'title' => __('Support'),
        'description' => __('Create a support ticket for account issues, verification help, or general assistance.'),
    ])

    <div class="space-y-4 rounded border border-stone-700 bg-stone-900/80 p-4 text-sm leading-7 text-stone-300">
        <p>
            {{ __('Describe your issue and provide a contact email so our support team can reply.') }}
        </p>
    </div>

    <livewire:public.support.support-ticket-form />
</section>
