<div class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Login'),
        'description' => __('Access your public account after email activation.'),
    ])

    @if (session('status') !== null)
        <div class="laac-feedback laac-state-success p-4 text-sm">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error') !== null)
        <div class="laac-feedback laac-state-danger p-4 text-sm" role="alert">
            {{ __(session('error')) }}
        </div>
    @endif

    <livewire:public.auth.login-form />
</div>
