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
        <div class="mb-4 laac-feedback laac-state-success p-4 text-sm">
            <p class="font-semibold text-laac-success-text">{{ __('Account created.') }}</p>
            <p class="mt-2">
                {{ __('Your account is waiting for email activation. Check your mailbox for the activation link.') }}
            </p>
            <p class="mt-2">
                <a
                    class="text-laac-success-text underline hover:text-laac-success-heading"
                    href="{{ public_route('verification.resend.show') }}"
                >
                    {{ __('Request a new activation link') }}
                </a>
            </p>
        </div>
    @endif

    @if ($rateLimitMessage !== null)
        <div class="mb-4 laac-feedback laac-state-danger p-4 text-sm">
            {{ $rateLimitMessage }}
        </div>
    @endif

    @error('registration')
        <div class="mb-4 laac-feedback laac-state-danger p-4 text-sm">
            {{ $message }}
        </div>
    @enderror

    <form class="mt-6 space-y-5" wire:submit="register">
        <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Nickname') }}</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="text"
                    wire:model="nickname"
                    x-on:input.capture="normalizeNicknameInput($el)"
                    x-on:blur.capture="normalizeNicknameInput($el, true)"
                    autocomplete="username"
                >
                @error('nickname')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Email') }}</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="email"
                    wire:model="email"
                    autocomplete="email"
                >
                @error('email')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Password') }}</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="password"
                    wire:model="password"
                    autocomplete="new-password"
                >
                @error('password')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Repeat Password') }}</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="password"
                    wire:model="passwordConfirmation"
                    autocomplete="new-password"
                >
            </label>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <x-forms.searchable-option-picker
                :label="__('Country')"
                :selected-label="$selectedCountryLabel"
                search-model="countrySearch"
                :options="$filteredCountryOptions"
                :selected-value="$selectedCountryCode"
                select-action="selectCountry"
                focus-action="prepareCountrySearch"
                blur-action="restoreCountrySearch"
                :placeholder="__('Search country name or code')"
                error-name="country_code"
            />

            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Gender') }}</span>
                <select
                    class="laac-field mt-2 w-full"
                    wire:model="gender"
                >
                    <option value="">{{ __('Choose...') }}</option>
                    @foreach ($genderOptions as $genderValue => $genderLabel)
                        <option value="{{ $genderValue }}">{{ __($genderLabel) }}</option>
                    @endforeach
                </select>
                @error('gender')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="block min-w-0 text-sm">
                <span class="laac-field-label">{{ __('Phone Prefix') }}</span>
                <select
                    class="laac-field mt-2 w-full max-w-full"
                    wire:model="phoneCountryCode"
                >
                    <option value="">{{ __('Optional') }}</option>
                    @foreach ($phoneCountryCodeOptions as $phoneCode => $phoneCodeLabel)
                        <option value="{{ $phoneCode }}">{{ $phoneCodeLabel }}</option>
                    @endforeach
                </select>
                @error('phone_country_code')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
                <span class="mt-2 block text-xs text-laac-dim">
                    {{ __('Suggested from Country. You can select a different prefix.') }}
                </span>
            </label>

            <label class="block min-w-0 text-sm">
                <span class="laac-field-label">{{ __('Phone Number') }}</span>
                <input
                    class="laac-field mt-2 w-full"
                    type="text"
                    wire:model="phoneNumber"
                    autocomplete="tel-national"
                >
                @error('phone_number')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>
        </div>

        @if ($requiredAgreements !== [])
            <section class="space-y-3">
                <h2 class="laac-section-label">
                    {{ __('Required agreements') }}
                </h2>

                @error('accepted_agreement_versions')
                    <div class="laac-feedback laac-state-danger p-4 text-sm">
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

                    <article class="laac-panel laac-panel--inset">
                        <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                            <div>
                                <h3 class="font-semibold text-laac-text">{{ $agreement->title }}</h3>
                                <p class="mt-1 text-xs uppercase tracking-wide text-laac-dim">
                                    {{ __('Required') }} · {{ __('Version :version', ['version' => $agreement->version]) }}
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
                <h2 class="text-sm font-semibold uppercase tracking-wide text-laac-muted">
                    {{ __('Optional agreements') }}
                </h2>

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
                                class="rounded border border-laac-border-strong px-3 py-1 text-sm font-semibold text-laac-strong
                                    transition hover:border-laac-accent hover:text-laac-accent-heading"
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

        <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::Registration" livewire />

        <div class="flex items-center gap-3">
            <button
                class="laac-button"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="register"
            >
                {{ __('Create Account') }}
            </button>

            <span class="text-sm text-laac-muted" wire:loading wire:target="register">
                {{ __('Creating account...') }}
            </span>
        </div>
    </form>

    @if ($openAgreement !== null)
        <x-agreements.preview-dialog
            :agreement="$openAgreement" title-id="registration-agreement-title"
        />
    @endif
</div>
