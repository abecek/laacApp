<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Server',
        'title' => 'Server Rules',
        'description' => 'Public rules placeholder for future versioned consent and moderation workflows.',
    ])

    <div class="space-y-4 rounded border border-stone-700 bg-stone-900/80 p-4 text-sm leading-7 text-stone-300">
        <p>
            The final server rules content will be managed later. For now, this page exists so registration, navigation,
            and future consent flows can link to a real public route instead of a placeholder anchor.
        </p>

        <div class="rounded border border-stone-700 bg-stone-950/70 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Future Consent Flow</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5">
                <li>Rules may become versioned and split into required or optional agreements.</li>
                <li>Users should open the relevant agreement modal before they can accept it.</li>
                <li>Login may require accepting the latest required agreement versions.</li>
                <li>Declining required agreements may block account access until accepted.</li>
            </ul>
        </div>

        <p class="text-stone-400">
            No database-backed rules, modal confirmation, or consent version storage is implemented in this milestone.
        </p>
    </div>
</section>
