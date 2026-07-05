<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Support',
        'title' => 'Support',
        'description' => 'Create a support ticket for account issues, verification help, or general assistance.',
    ])

    <div class="space-y-4 rounded border border-stone-700 bg-stone-900/80 p-4 text-sm leading-7 text-stone-300">
        <p>
            This form creates a persistent support ticket in the application database. Guests can submit a request with
            a contact email, and authenticated users can also attach screenshots.
        </p>

        <p class="text-stone-400">
            Password-security reports from dedicated email links will be added in a later milestone and are not exposed
            from this generic support form yet.
        </p>
    </div>

    <livewire:public.support.support-ticket-form />
</section>
