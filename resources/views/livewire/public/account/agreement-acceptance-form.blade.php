@php
    /** @var list<\App\Application\Consent\Data\RequiredAgreementData> $missingRequiredAgreements */
    /** @var list<\App\Application\Consent\Data\RequiredAgreementData> $optionalAgreements */
    /** @var list<int> $viewedAgreementIds */
    /** @var list<int> $acceptedAgreementIds */
    /** @var \App\Application\Consent\Data\RequiredAgreementData|null $openAgreement */
@endphp

<div class="space-y-6">
    @if ($missingRequiredAgreements === [] && $optionalAgreements === [])
        <div class="laac-feedback laac-state-success p-4 text-sm">
            {{ __('All required agreements are accepted.') }}
        </div>

        @include(public_theme_view('partials.content.back-link'), [
            'url' => public_route('account.dashboard'),
        ])
    @else
        <form class="space-y-5" wire:submit="accept">
            @error('accepted_agreement_versions')
                <div class="laac-feedback laac-state-danger p-4 text-sm">
                    {{ $message }}
                </div>
            @enderror

            @if ($missingRequiredAgreements !== [])
                <section class="space-y-3">
                    <div>
                        <h2 class="laac-section-label">
                            {{ __('Required agreements') }}
                        </h2>
                        <p class="mt-1 text-sm text-laac-muted">
                            {{ __('These agreements must be reviewed and accepted before account access continues.') }}
                        </p>
                    </div>

                    @foreach ($missingRequiredAgreements as $agreement)
                        @php
                            $hasViewedAgreement = in_array(
                                $agreement->agreementVersionId,
                                $viewedAgreementIds,
                                true,
                            );
                        @endphp

                        <article class="laac-panel laac-panel--inset">
                            <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                                <div>
                                    <h3 class="font-semibold text-laac-text">{{ $agreement->title }}</h3>
                                    <p class="mt-1 text-xs uppercase tracking-wide text-laac-dim">
                                        {{ __('Required') }} · {{ __('Version :version', ['version' => $agreement->version]) }}
                                    </p>
                                </div>

                                <button
                                    class="rounded border border-laac-accent-border/70 px-3 py-1 text-sm font-semibold
                                        text-laac-accent-text transition hover:border-laac-accent hover:text-laac-accent-heading"
                                    type="button"
                                    wire:click="openAgreementModal({{ $agreement->agreementVersionId }})"
                                >
                                    {{ __('Read :title', ['title' => $agreement->title]) }}
                                </button>
                            </div>

                            <label class="mt-4 flex gap-3 text-sm text-laac-body">
                                <input
                                    class="mt-1 rounded border-laac-border-strong bg-laac-canvas text-laac-accent-strong
                                        focus:ring-laac-accent disabled:cursor-not-allowed disabled:opacity-50"
                                    type="checkbox"
                                    value="{{ $agreement->agreementVersionId }}"
                                    wire:model="acceptedAgreementIds"
                                    @disabled(! $hasViewedAgreement)
                                >
                                <span>
                                    {{ __('I accept :title version :version.', ['title' => $agreement->title, 'version' => $agreement->version]) }}
                                    <span class="mt-1 block text-xs text-laac-dim">
                                        {{ __('You must open and review this agreement before accepting it.') }}
                                    </span>
                                </span>
                            </label>
                        </article>
                    @endforeach
                </section>
            @endif

            @if ($optionalAgreements !== [])
                <section class="space-y-3">
                    <div>
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-laac-muted">
                            {{ __('Optional agreements') }}
                        </h2>
                        <p class="mt-1 text-sm text-laac-dim">
                            {{ __('Optional agreements can be accepted now, but they do not block account access.') }}
                        </p>
                    </div>

                    @foreach ($optionalAgreements as $agreement)
                        <article class="laac-panel laac-panel--inset">
                            <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                                <div>
                                    <h3 class="font-semibold text-laac-text">{{ $agreement->title }}</h3>
                                    <p class="mt-1 text-xs uppercase tracking-wide text-laac-dim">
                                        {{ __('Optional') }} · {{ __('Version :version', ['version' => $agreement->version]) }}
                                    </p>
                                </div>

                                <button
                                    class="rounded border border-laac-border-strong px-3 py-1 text-sm font-semibold
                                        text-laac-strong transition hover:border-laac-accent hover:text-laac-accent-heading"
                                    type="button"
                                    wire:click="openAgreementModal({{ $agreement->agreementVersionId }})"
                                >
                                    {{ __('Read :title', ['title' => $agreement->title]) }}
                                </button>
                            </div>

                            <label class="mt-4 flex gap-3 text-sm text-laac-body">
                                <input
                                    class="mt-1 rounded border-laac-border-strong bg-laac-canvas text-laac-accent-strong
                                        focus:ring-laac-accent"
                                    type="checkbox"
                                    value="{{ $agreement->agreementVersionId }}"
                                    wire:model="acceptedAgreementIds"
                                >
                                <span>{{ __('I accept :title version :version.', ['title' => $agreement->title, 'version' => $agreement->version]) }}</span>
                            </label>
                        </article>
                    @endforeach
                </section>
            @endif

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <a
                    class="laac-link text-sm font-medium"
                    href="{{ public_route('account.dashboard') }}"
                >
                    {{ __('Back') }}
                </a>

                <button
                    class="laac-button"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="accept"
                >
                    {{ __('Accept Agreements') }}
                </button>
            </div>
        </form>
    @endif

    @if ($openAgreement !== null)
        <x-agreements.preview-dialog
            :agreement="$openAgreement" title-id="account-agreement-title"
        />
    @endif
</div>
