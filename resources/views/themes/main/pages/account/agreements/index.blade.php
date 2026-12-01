<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => 'Account',
        'title' => 'Account Agreements',
        'description' => 'Review and accept current agreement versions before continuing to your account.',
    ])

    @if (session('status'))
        <div class="mb-4 laac-feedback laac-state-success p-4 text-sm">
            {{ session('status') }}
        </div>
    @endif

    <livewire:public.account.agreement-acceptance-form />
</section>
