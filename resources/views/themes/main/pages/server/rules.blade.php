@php
    /** @var \App\Application\Consent\Data\RequiredAgreementData|null $serverRulesAgreement */
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Server',
        'title' => $serverRulesAgreement?->title ?? 'Server Rules',
        'description' => $serverRulesAgreement === null
            ? 'Server rules are not available yet.'
            : 'Current public rule set for account registration and account access.',
    ])

    @if ($serverRulesAgreement === null)
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4 text-sm leading-7 text-stone-300">
            Server rules content has not been published yet.
        </div>
    @else
        <article class="space-y-4 rounded border border-stone-700 bg-stone-900/80 p-4 text-sm leading-7 text-stone-300">
            <p class="text-xs font-semibold uppercase tracking-wide text-stone-500">
                Version {{ $serverRulesAgreement->version }}
            </p>

            @include('themes.main.partials.content.body', [
                'body' => $serverRulesAgreement->body,
                'bodyFormat' => $serverRulesAgreement->bodyFormat,
                'emptyMessage' => 'Server rules content is empty.',
            ])
        </article>
    @endif
</section>
