<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Create Support Ticket',
        'description' => 'Create an authenticated support ticket linked to your account.',
    ])

    <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
        <livewire:public.support.support-ticket-form mode="account" />
    </div>

    @include('themes.main.partials.content.back-link', [
        'url' => public_route('account.support.index'),
    ])
</section>
