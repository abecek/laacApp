<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Login',
        'description' => 'Access your public account after email activation.',
    ])

    @if (session('status') !== null)
        <div class="rounded border border-emerald-800 bg-emerald-950/30 p-4 text-sm text-emerald-100">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error') !== null)
        <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ session('error') }}
        </div>
    @endif

    <livewire:public.auth.login-form />
</div>
