<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Account Security'),
        'title' => __('Cancel Two-Factor Reset'),
        'description' => __('Cancel the pending reset if you did not request it.'),
    ])
    <form method="POST" action="{{ public_route('two-factor.recovery.cancel.store', ['resetRequest' => $resetRequest, 'token' => $token]) }}">
        @csrf
        <button class="rounded border border-laac-destructive-fill bg-laac-destructive-fill px-4 py-2 text-sm font-semibold text-laac-on-destructive"
            type="submit">{{ __('Cancel pending reset') }}</button>
    </form>
</section>
