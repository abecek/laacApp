<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Login',
        'description' => 'Access your public account after email activation.',
    ])

    <livewire:public.auth.login-form />
</div>
