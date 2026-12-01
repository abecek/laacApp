@php
    /** @var \App\Application\Consent\Data\RequiredAgreementData|null $serverRulesAgreement */
@endphp

<section class="space-y-6">
    @include(public_theme_view('partials.content.section-header'), [
        'eyebrow' => __('Server'),
        'title' => $serverRulesAgreement?->title ?? 'Server Rules',
        'description' => $serverRulesAgreement === null
            ? 'Server rules are not available yet.'
            : 'Current public rule set for account registration and account access.',
    ])

    @if ($serverRulesAgreement === null)
        <div class="laac-panel text-sm leading-7 text-laac-body">
            {{ __('Server rules content has not been published yet.') }}
        </div>
    @else
        <article class="laac-panel space-y-4 text-sm leading-7 text-laac-body">
            <p class="text-xs font-semibold uppercase tracking-wide text-laac-dim">
                Version {{ $serverRulesAgreement->version }}
            </p>

            @include(public_theme_view('partials.content.body'), [
                'body' => $serverRulesAgreement->body,
                'bodyFormat' => $serverRulesAgreement->bodyFormat,
                'emptyMessage' => __('Server rules content is empty.'),
            ])
        </article>
    @endif
</section>
