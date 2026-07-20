@php
    /** @var list<\App\Application\Consent\Data\RequiredAgreementData> $missingRequiredAgreements */
    /** @var list<\App\Application\Consent\Data\RequiredAgreementData> $optionalAgreements */
    /** @var list<int> $viewedAgreementIds */
    /** @var list<int> $acceptedAgreementIds */
    /** @var \App\Application\Consent\Data\RequiredAgreementData|null $openAgreement */
@endphp

<div class="space-y-6">
    @if ($missingRequiredAgreements === [] && $optionalAgreements === [])
        <div class="rounded border border-emerald-800 bg-emerald-950/30 p-4 text-sm text-emerald-100">
            All required agreements are accepted.
        </div>

        @include('themes.main.partials.content.back-link', [
            'url' => public_route('account.dashboard'),
        ])
    @else
        <form class="space-y-5" wire:submit="accept">
            @error('accepted_agreement_versions')
                <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
                    {{ $message }}
                </div>
            @enderror

            @if ($missingRequiredAgreements !== [])
                <section class="space-y-3">
                    <div>
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
                            Required agreements
                        </h2>
                        <p class="mt-1 text-sm text-stone-400">
                            These agreements must be reviewed and accepted before account access continues.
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

                        <article class="rounded border border-stone-700 bg-stone-950/70 p-4">
                            <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                                <div>
                                    <h3 class="font-semibold text-stone-100">{{ $agreement->title }}</h3>
                                    <p class="mt-1 text-xs uppercase tracking-wide text-stone-500">
                                        Required · Version {{ $agreement->version }}
                                    </p>
                                </div>

                                <button
                                    class="rounded border border-amber-500/70 px-3 py-1 text-sm font-semibold
                                        text-amber-200 transition hover:border-amber-300 hover:text-amber-100"
                                    type="button"
                                    wire:click="openAgreementModal({{ $agreement->agreementVersionId }})"
                                >
                                    Read {{ $agreement->title }}
                                </button>
                            </div>

                            <label class="mt-4 flex gap-3 text-sm text-stone-300">
                                <input
                                    class="mt-1 rounded border-stone-600 bg-stone-950 text-amber-400
                                        focus:ring-amber-300 disabled:cursor-not-allowed disabled:opacity-50"
                                    type="checkbox"
                                    value="{{ $agreement->agreementVersionId }}"
                                    wire:model="acceptedAgreementIds"
                                    @disabled(! $hasViewedAgreement)
                                >
                                <span>
                                    I accept {{ $agreement->title }} version {{ $agreement->version }}.
                                    <span class="mt-1 block text-xs text-stone-500">
                                        You must open and review this agreement before accepting it.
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
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-stone-400">
                            Optional agreements
                        </h2>
                        <p class="mt-1 text-sm text-stone-500">
                            Optional agreements can be accepted now, but they do not block account access.
                        </p>
                    </div>

                    @foreach ($optionalAgreements as $agreement)
                        <article class="rounded border border-stone-700 bg-stone-950/50 p-4">
                            <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                                <div>
                                    <h3 class="font-semibold text-stone-100">{{ $agreement->title }}</h3>
                                    <p class="mt-1 text-xs uppercase tracking-wide text-stone-500">
                                        Optional · Version {{ $agreement->version }}
                                    </p>
                                </div>

                                <button
                                    class="rounded border border-stone-600 px-3 py-1 text-sm font-semibold
                                        text-stone-200 transition hover:border-amber-300 hover:text-amber-100"
                                    type="button"
                                    wire:click="openAgreementModal({{ $agreement->agreementVersionId }})"
                                >
                                    Read {{ $agreement->title }}
                                </button>
                            </div>

                            <label class="mt-4 flex gap-3 text-sm text-stone-300">
                                <input
                                    class="mt-1 rounded border-stone-600 bg-stone-950 text-amber-400
                                        focus:ring-amber-300"
                                    type="checkbox"
                                    value="{{ $agreement->agreementVersionId }}"
                                    wire:model="acceptedAgreementIds"
                                >
                                <span>I accept {{ $agreement->title }} version {{ $agreement->version }}.</span>
                            </label>
                        </article>
                    @endforeach
                </section>
            @endif

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <a
                    class="text-sm font-medium text-amber-300 transition hover:text-amber-200"
                    href="{{ public_route('account.dashboard') }}"
                >
                    Back
                </a>

                <button
                    class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold
                        text-stone-950 transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="accept"
                >
                    Accept Agreements
                </button>
            </div>
        </form>
    @endif

    @if ($openAgreement !== null)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="account-agreement-title"
        >
            <div class="max-h-[85vh] w-full max-w-2xl overflow-hidden rounded border border-stone-700 bg-stone-950 shadow-xl">
                <div class="flex items-start justify-between gap-4 border-b border-stone-800 p-4">
                    <div>
                        <h2 id="account-agreement-title" class="text-lg font-semibold text-amber-200">
                            {{ $openAgreement->title }}
                        </h2>
                        <p class="mt-1 text-xs uppercase tracking-wide text-stone-500">
                            Version {{ $openAgreement->version }}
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

                <div class="max-h-[60vh] overflow-y-auto p-4">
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
