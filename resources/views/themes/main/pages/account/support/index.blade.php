<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('My Support Tickets'),
        'description' => __('Review your authenticated support tickets and continue open conversations with staff.'),
    ])

    <div class="flex justify-start">
        <a
            class="laac-button"
            href="{{ public_route('account.support.create') }}"
        >
            {{ __('Create new support ticket') }}
        </a>
    </div>

    <livewire:public.support.account-support-ticket-list />

    @include(public_theme_view('partials.content.back-link'), [
        'url' => public_route('account.dashboard'),
    ])
</section>
