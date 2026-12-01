<div class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account'),
        'title' => __('Logout requires confirmation'),
        'description' => __('Opening the logout address does not end your session.'),
    ])

    <div class="rounded border border-laac-accent-border-muted bg-laac-accent-surface/30 p-4 text-sm text-laac-accent-heading">
        {{ __('Use the Logout button in the account navigation to submit the protected logout form.') }}
    </div>

    @include(public_theme_view('partials.content.back-link'), [
        'url' => public_route('home'),
        'label' => 'Back to home',
    ])
</div>
