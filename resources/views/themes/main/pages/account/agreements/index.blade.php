@php
    /** @var list<\App\Application\Consent\Data\RequiredAgreementData> $missingAgreements */
    /** @var \Illuminate\Support\ViewErrorBag $errors */
@endphp

<section class="space-y-6">
    @include('themes.main.partials.content.section-header', [
        'eyebrow' => 'Account',
        'title' => 'Required Agreements',
        'description' => 'Review and accept the current required agreement versions to continue using your account.',
    ])

    @if (session('status'))
        <div class="mb-4 rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            {{ session('status') }}
        </div>
    @endif

    @if ($missingAgreements === [])
        <div class="rounded border border-emerald-800 bg-emerald-950/30 p-4 text-sm text-emerald-100">
            All required agreements are accepted.
        </div>

        @include('themes.main.partials.content.back-link', [
            'label' => 'Back',
            'fallbackRoute' => 'account.dashboard',
        ])
    @else
        <form class="space-y-5" method="POST" action="{{ route('account.agreements.accept') }}">
            @csrf

            @error('agreement_versions')
                <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
                    {{ $message }}
                </div>
            @enderror

            @foreach ($missingAgreements as $missingAgreement)
                <article class="rounded border border-stone-700 bg-stone-950/60 p-4">
                    <div class="flex flex-col gap-1 border-b border-stone-800 pb-3 md:flex-row md:items-center md:justify-between">
                        <h2 class="text-base font-semibold text-amber-200">
                            {{ $missingAgreement->title }}
                        </h2>
                        <span class="text-xs uppercase tracking-wide text-stone-500">
                            Version {{ $missingAgreement->version }}
                        </span>
                    </div>

                    <div class="mt-4 max-h-72 overflow-y-auto whitespace-pre-line text-sm leading-6 text-stone-300">
                        {{ $missingAgreement->body }}
                    </div>

                    <label class="mt-4 flex gap-3 rounded border border-stone-700 bg-stone-900/70 p-3 text-sm text-stone-200">
                        <input
                            class="mt-1 rounded border-stone-600 bg-stone-950 text-amber-400 focus:ring-amber-300"
                            type="checkbox"
                            name="agreement_versions[]"
                            value="{{ $missingAgreement->agreementVersionId }}"
                            required
                        >
                        <span>
                            I accept {{ $missingAgreement->title }} version {{ $missingAgreement->version }}.
                        </span>
                    </label>
                </article>
            @endforeach

            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300"
                type="submit"
            >
                Accept Required Agreements
            </button>
        </form>
    @endif
</section>
