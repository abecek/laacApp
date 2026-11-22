<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Account'),
        'title' => __('My Support Tickets'),
        'description' => __('Review your authenticated support tickets and continue open conversations with staff.'),
    ])

    <div class="flex justify-start">
        <a
            class="inline-flex items-center rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950 transition hover:bg-amber-300"
            href="{{ public_route('account.support.create') }}"
        >
            {{ __('Create new support ticket') }}
        </a>
    </div>

    <livewire:public.support.account-support-ticket-list />

    @include('themes.main.partials.content.back-link', [
        'url' => public_route('account.dashboard'),
    ])
</section>
