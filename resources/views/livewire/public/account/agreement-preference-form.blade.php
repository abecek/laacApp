@php
    /** @var list<\App\Application\Consent\Data\AgreementPreferenceItemData> $requiredAgreements */
    /** @var list<\App\Application\Consent\Data\AgreementPreferenceItemData> $optionalAgreements */
    /** @var \App\Application\Consent\Data\AgreementPreferenceItemData|null $openAgreement */
@endphp

<div class="space-y-6">
    @if (session('status'))
        <div class="laac-feedback laac-state-success p-4 text-sm">
            {{ session('status') }}
        </div>
    @endif

    <section class="space-y-3">
        <div>
            <h2 class="laac-section-label">
                {{ __('Required agreements') }}
            </h2>
            <p class="mt-1 text-sm text-laac-muted">
                {{ __('Required agreements are part of account access history and cannot be unchecked here.') }}
            </p>
        </div>

        @forelse ($requiredAgreements as $agreement)
            <article class="laac-panel laac-panel--inset">
                <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                    <div>
                        <h3 class="font-semibold text-laac-text">{{ $agreement->title }}</h3>
                        <p class="mt-1 text-xs uppercase tracking-wide text-laac-dim">
                            {{ __('Required') }} · {{ __('Version :version', ['version' => $agreement->version]) }}
                        </p>
                        <p class="mt-2 text-sm text-laac-muted">
                            {{ __('Status: :status', ['status' => $agreement->isAccepted ? __('Accepted') : __('Not accepted')]) }}
                        </p>
                    </div>

                    <button
                        class="rounded border border-laac-accent-border/70 px-3 py-1 text-sm font-semibold text-laac-accent-text
                            transition hover:border-laac-accent hover:text-laac-accent-heading"
                        type="button"
                        wire:click="openAgreementModal({{ $agreement->agreementVersionId }})"
                    >
                        {{ __('Read :title', ['title' => $agreement->title]) }}
                    </button>
                </div>
            </article>
        @empty
            @include(public_theme_view('partials.content.empty-state'), [
                'message' => __('No required agreements are currently published.'),
            ])
        @endforelse
    </section>

    <section class="space-y-3">
        <div>
            <h2 class="text-sm font-semibold uppercase tracking-wide text-laac-body">
                {{ __('Optional agreements') }}
            </h2>
            <p class="mt-1 text-sm text-laac-dim">
                {{ __('Optional agreements can be changed at any time and never block account access.') }}
            </p>
        </div>

        @error('agreement_version')
            <div class="laac-feedback laac-state-danger p-4 text-sm">
                {{ $message }}
            </div>
        @enderror

        @forelse ($optionalAgreements as $agreement)
            @php
                $toggleButtonClass = $agreement->isAccepted
                    ? 'border-laac-consent-withdraw-border/70 text-laac-consent-withdraw-text '
                        .'hover:border-laac-consent-withdraw-hover-border hover:text-laac-consent-withdraw-hover-text'
                    : 'border-laac-consent-accept-border/70 text-laac-consent-accept-text '
                        .'hover:border-laac-consent-accept-border hover:text-laac-consent-accept-hover-text';
            @endphp

            <article class="laac-panel laac-panel--inset">
                <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                    <div>
                        <h3 class="font-semibold text-laac-text">{{ $agreement->title }}</h3>
                        <p class="mt-1 text-xs uppercase tracking-wide text-laac-dim">
                            {{ __('Optional') }} · {{ __('Version :version', ['version' => $agreement->version]) }}
                        </p>
                        <p class="mt-2 text-sm text-laac-muted">
                            {{ __('Status: :status', ['status' => $agreement->isAccepted ? __('Accepted') : __('Not accepted')]) }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button
                            class="rounded border border-laac-border-strong px-3 py-1 text-sm font-semibold text-laac-strong
                                transition hover:border-laac-accent hover:text-laac-accent-heading"
                            type="button"
                            wire:click="openAgreementModal({{ $agreement->agreementVersionId }})"
                        >
                            {{ __('Read :title', ['title' => $agreement->title]) }}
                        </button>

                        <button
                            class="rounded border px-3 py-1 text-sm font-semibold transition
                                {{ $toggleButtonClass }}"
                            type="button"
                            wire:click="toggleOptional({{ $agreement->agreementVersionId }})"
                        >
                            {{ $agreement->isAccepted ? __('Disable') : __('Enable') }}
                        </button>
                    </div>
                </div>
            </article>
        @empty
            @include(public_theme_view('partials.content.empty-state'), [
                'message' => __('No optional agreements are currently published.'),
            ])
        @endforelse
    </section>

    @include(public_theme_view('partials.content.back-link'), [
        'url' => public_route('account.dashboard'),
    ])

    @if ($openAgreement !== null)
        <x-agreements.preview-dialog
            :agreement="$openAgreement" title-id="agreement-preference-title" :show-requirement="true"
        />
    @endif
</div>
