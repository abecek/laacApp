@php
    /** @var list<\App\Application\Consent\Data\AgreementPreferenceItemData> $requiredAgreements */
    /** @var list<\App\Application\Consent\Data\AgreementPreferenceItemData> $optionalAgreements */
    /** @var \App\Application\Consent\Data\AgreementPreferenceItemData|null $openAgreement */
@endphp

<div class="space-y-6">
    @if (session('status'))
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            {{ session('status') }}
        </div>
    @endif

    <section class="space-y-3">
        <div>
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
                Required agreements
            </h2>
            <p class="mt-1 text-sm text-stone-400">
                Required agreements are part of account access history and cannot be unchecked here.
            </p>
        </div>

        @forelse ($requiredAgreements as $agreement)
            <article class="rounded border border-stone-700 bg-stone-950/70 p-4">
                <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                    <div>
                        <h3 class="font-semibold text-stone-100">{{ $agreement->title }}</h3>
                        <p class="mt-1 text-xs uppercase tracking-wide text-stone-500">
                            Required · Version {{ $agreement->version }}
                        </p>
                        <p class="mt-2 text-sm text-stone-400">
                            Status: {{ $agreement->isAccepted ? 'Accepted' : 'Not accepted' }}
                        </p>
                    </div>

                    <button
                        class="rounded border border-amber-500/70 px-3 py-1 text-sm font-semibold text-amber-200
                            transition hover:border-amber-300 hover:text-amber-100"
                        type="button"
                        wire:click="openAgreementModal({{ $agreement->agreementVersionId }})"
                    >
                        Read {{ $agreement->title }}
                    </button>
                </div>
            </article>
        @empty
            @include('themes.main.partials.content.empty-state', [
                'message' => 'No required agreements are currently published.',
            ])
        @endforelse
    </section>

    <section class="space-y-3">
        <div>
            <h2 class="text-sm font-semibold uppercase tracking-wide text-stone-300">
                Optional agreements
            </h2>
            <p class="mt-1 text-sm text-stone-500">
                Optional agreements can be changed at any time and never block account access.
            </p>
        </div>

        @error('agreement_version')
            <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
                {{ $message }}
            </div>
        @enderror

        @forelse ($optionalAgreements as $agreement)
            @php
                $toggleButtonClass = $agreement->isAccepted
                    ? 'border-red-500/70 text-red-200 hover:border-red-300 hover:text-red-100'
                    : 'border-emerald-500/70 text-emerald-200 hover:border-emerald-300 hover:text-emerald-100';
            @endphp

            <article class="rounded border border-stone-700 bg-stone-950/50 p-4">
                <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                    <div>
                        <h3 class="font-semibold text-stone-100">{{ $agreement->title }}</h3>
                        <p class="mt-1 text-xs uppercase tracking-wide text-stone-500">
                            Optional · Version {{ $agreement->version }}
                        </p>
                        <p class="mt-2 text-sm text-stone-400">
                            Status: {{ $agreement->isAccepted ? 'Accepted' : 'Not accepted' }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button
                            class="rounded border border-stone-600 px-3 py-1 text-sm font-semibold text-stone-200
                                transition hover:border-amber-300 hover:text-amber-100"
                            type="button"
                            wire:click="openAgreementModal({{ $agreement->agreementVersionId }})"
                        >
                            Read {{ $agreement->title }}
                        </button>

                        <button
                            class="rounded border px-3 py-1 text-sm font-semibold transition
                                {{ $toggleButtonClass }}"
                            type="button"
                            wire:click="toggleOptional({{ $agreement->agreementVersionId }})"
                        >
                            {{ $agreement->isAccepted ? 'Disable' : 'Enable' }}
                        </button>
                    </div>
                </div>
            </article>
        @empty
            @include('themes.main.partials.content.empty-state', [
                'message' => 'No optional agreements are currently published.',
            ])
        @endforelse
    </section>

    @include('themes.main.partials.content.back-link', [
        'url' => public_route('account.dashboard'),
    ])

    @if ($openAgreement !== null)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="agreement-preference-title"
        >
            <div
                class="max-h-[85vh] w-full max-w-2xl overflow-hidden rounded border border-stone-700 bg-stone-950
                    shadow-xl"
            >
                <div class="flex items-start justify-between gap-4 border-b border-stone-800 p-4">
                    <div>
                        <h2 id="agreement-preference-title" class="text-lg font-semibold text-amber-200">
                            {{ $openAgreement->title }}
                        </h2>
                        <p class="mt-1 text-xs uppercase tracking-wide text-stone-500">
                            {{ ucfirst($openAgreement->requirement) }} · Version {{ $openAgreement->version }}
                        </p>
                    </div>

                    <button
                        class="text-sm font-semibold text-stone-400 transition hover:text-amber-200"
                        type="button"
                        wire:click="closeAgreementModal"
                    >
                        Close
                    </button>
                </div>

                <div class="theme-scrollbar max-h-[60vh] overflow-y-auto p-4">
                    @include('themes.main.partials.content.body', [
                        'body' => $openAgreement->body,
                        'bodyFormat' => $openAgreement->bodyFormat,
                        'emptyMessage' => 'Agreement content is empty.',
                    ])
                </div>
            </div>
        </div>
    @endif
</div>
