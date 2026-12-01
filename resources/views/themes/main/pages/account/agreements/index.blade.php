<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Account Agreements'),
        'description' => __('Review and accept current agreement versions before continuing to your account.'),
    ])

    @if (session('status'))
        <div class="mb-4 laac-feedback laac-state-success p-4 text-sm">
            {{ session('status') }}
        </div>
    @endif

    <livewire:public.account.agreement-acceptance-form />
</section>
