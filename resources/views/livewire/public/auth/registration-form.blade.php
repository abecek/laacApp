@php
    /** @var array<string, string> $countryOptions */
    /** @var array<string, string> $filteredCountryOptions */
    /** @var array<string, string> $genderOptions */
    /** @var array<string, string> $phoneCountryCodeOptions */
    /** @var string $countrySearch */
    /** @var string $selectedCountryCode */
    /** @var string $selectedCountryLabel */
    /** @var bool $isRegistered */
    /** @var list<int> $viewedAgreementIds */
    /** @var list<int> $acceptedAgreementIds */
    /** @var string|null $rateLimitMessage */
    /** @var \App\Application\Consent\Data\RequiredAgreementData|null $serverRulesAgreement */
    /** @var list<\App\Application\Consent\Data\RequiredAgreementData> $requiredAgreements */
    /** @var list<\App\Application\Consent\Data\RequiredAgreementData> $optionalAgreements */
    /** @var \App\Application\Consent\Data\RequiredAgreementData|null $openAgreement */
@endphp

<div
    id="registration-form"
    class="scroll-mt-24"
    x-data
    x-on:public-registration-created.window="
        $nextTick(() => $el.scrollIntoView({
            behavior: 'smooth',
            block: 'start',
        }))
    "
>
    @if ($isRegistered)
        <div class="mb-4 rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            <p class="font-semibold text-emerald-200">Account created.</p>
            <p class="mt-2">
                Your account is waiting for email activation. Check your mailbox for the activation link.
            </p>
            <p class="mt-2">
                <a
                    class="text-emerald-200 underline hover:text-emerald-100"
                    href="{{ public_route('verification.resend.show') }}"
                >
                    Request a new activation link
                </a>
            </p>
        </div>
    @endif

    @if ($rateLimitMessage !== null)
        <div class="mb-4 rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $rateLimitMessage }}
        </div>
    @endif

    @error('registration')
        <div class="mb-4 rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $message }}
        </div>
    @enderror

    <form class="mt-6 space-y-5" wire:submit="register">
        <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Nickname</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="text"
                    wire:model="nickname"
                    x-on:input.capture="normalizeNicknameInput($el)"
                    x-on:blur.capture="normalizeNicknameInput($el, true)"
                    autocomplete="username"
                >
                @error('nickname')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Email</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="email"
                    wire:model="email"
                    autocomplete="email"
                >
                @error('email')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Password</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="password"
                    wire:model="password"
                    autocomplete="new-password"
                >
                @error('password')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Repeat Password</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="password"
                    wire:model="passwordConfirmation"
                    autocomplete="new-password"
                >
            </label>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <x-forms.searchable-option-picker
                label="Country"
                :selected-label="$selectedCountryLabel"
                search-model="countrySearch"
                :options="$filteredCountryOptions"
                :selected-value="$selectedCountryCode"
                select-action="selectCountry"
                focus-action="prepareCountrySearch"
                blur-action="restoreCountrySearch"
                placeholder="Search country name or code"
                error-name="country_code"
            />

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Gender</span>
                <select
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    wire:model="gender"
                >
                    <option value="">Choose...</option>
                    @foreach ($genderOptions as $genderValue => $genderLabel)
                        <option value="{{ $genderValue }}">{{ $genderLabel }}</option>
                    @endforeach
                </select>
                @error('gender')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="block min-w-0 text-sm">
                <span class="font-semibold text-stone-200">Phone Prefix</span>
                <select
                    class="mt-2 w-full max-w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    wire:model="phoneCountryCode"
                >
                    <option value="">Optional</option>
                    @foreach ($phoneCountryCodeOptions as $phoneCode => $phoneCodeLabel)
                        <option value="{{ $phoneCode }}">{{ $phoneCodeLabel }}</option>
                    @endforeach
                </select>
                @error('phone_country_code')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
                <span class="mt-2 block text-xs text-stone-500">
                    Suggested from Country. You can select a different prefix.
                </span>
            </label>

            <label class="block min-w-0 text-sm">
                <span class="font-semibold text-stone-200">Phone Number</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="text"
                    wire:model="phoneNumber"
                    autocomplete="tel-national"
                >
                @error('phone_number')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>
        </div>

        @if ($requiredAgreements !== [])
            <section class="space-y-3">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
                    Required agreements
                </h2>

                @error('accepted_agreement_versions')
                    <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
                        {{ $message }}
                    </div>
                @enderror

                @foreach ($requiredAgreements as $agreement)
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
                                class="rounded border border-amber-500/70 px-3 py-1 text-sm font-semibold text-amber-200
                                    transition hover:border-amber-300 hover:text-amber-100"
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
                <h2 class="text-sm font-semibold uppercase tracking-wide text-stone-400">
                    Optional agreements
                </h2>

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
                                class="rounded border border-stone-600 px-3 py-1 text-sm font-semibold text-stone-200
                                    transition hover:border-amber-300 hover:text-amber-100"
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

        <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Registration" livewire />

        <div class="flex items-center gap-3">
            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="register"
            >
                Create Account
            </button>

            <span class="text-sm text-stone-400" wire:loading wire:target="register">
                Creating account...
            </span>
        </div>
    </form>

    @if ($openAgreement !== null)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="registration-agreement-title"
        >
            <div
                class="max-h-[85vh] w-full max-w-2xl overflow-hidden rounded border border-stone-700 bg-stone-950
                    shadow-xl"
            >
                <div class="flex items-start justify-between gap-4 border-b border-stone-800 p-4">
                    <div>
                        <h2 id="registration-agreement-title" class="text-lg font-semibold text-amber-200">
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
