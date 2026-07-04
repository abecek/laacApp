<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Account Agreements',
        'description' => 'Review and accept current agreement versions before continuing to your account.',
    ])

    @if (session('status'))
        <div class="mb-4 rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            {{ session('status') }}
        </div>
    @endif

    <livewire:public.account.agreement-acceptance-form />
</section>
