<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Support',
        'title' => 'Support',
        'description' => 'Public support placeholder for future account safety and ticket workflows.',
    ])

    <div class="space-y-4 rounded border border-stone-700 bg-stone-900/80 p-4 text-sm leading-7 text-stone-300">
        <p>
            The final support center will be added later. This placeholder gives public navigation and security emails a
            stable destination before ticket submission, moderation, and admin handling exist.
        </p>

        <div class="rounded border border-stone-700 bg-stone-950/70 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Future Security Ticket Flow</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5">
                <li>Users may report unauthorized password changes from future security notification links.</li>
                <li>Reports may temporarily restrict web and game login for a configurable number of days.</li>
                <li>The login flow must explain clearly why a restricted account cannot be used.</li>
                <li>Future game integration may optionally kick online characters from restricted accounts.</li>
            </ul>
        </div>

        <p class="text-stone-400">
            No ticket form, account restriction, game kick, or admin support panel is implemented in this milestone.
        </p>
    </div>
</section>
