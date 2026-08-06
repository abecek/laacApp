<div class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Logout requires confirmation',
        'description' => 'Opening the logout address does not end your session.',
    ])

    <div class="rounded border border-amber-700 bg-amber-950/30 p-4 text-sm text-amber-100">
        Use the Logout button in the account navigation to submit the protected logout form.
    </div>

    @include('themes.main.partials.content.back-link', [
        'url' => public_route('home'),
        'label' => 'Back to home',
    ])
</div>
