<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => __('Account Security'),
        'title' => __('Cancel Two-Factor Reset'),
        'description' => __('Cancel the pending reset if you did not request it.'),
    ])
    <form method="POST" action="{{ public_route('two-factor.recovery.cancel.store', ['resetRequest' => $resetRequest, 'token' => $token]) }}">
        @csrf
        <button class="rounded border border-red-400 bg-red-400 px-4 py-2 text-sm font-semibold text-stone-950"
            type="submit">{{ __('Cancel pending reset') }}</button>
    </form>
</section>
