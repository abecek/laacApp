@php
    /** @var array<string, string> $countryOptions */
    /** @var array<string, string> $filteredCountryOptions */
    /** @var array<string, string> $genderOptions */
    /** @var array<string, string> $phoneCountryCodeOptions */
    /** @var string $countrySearch */
    /** @var string $selectedCountryCode */
    /** @var string $selectedCountryLabel */
    /** @var bool $isRegistered */
    /** @var bool $acceptedServerRules */
    /** @var string|null $rateLimitMessage */
    /** @var \App\Application\Consent\Data\RequiredAgreementData|null $serverRulesAgreement */
@endphp

<div>
    @if ($isRegistered)
        <div class="mb-4 rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            <p class="font-semibold text-emerald-200">Account created.</p>
            <p class="mt-2">
                Your account is waiting for email activation. Check your mailbox for the activation link.
            </p>
            <p class="mt-2">
                <a
                    class="text-emerald-200 underline hover:text-emerald-100"
                    href="{{ route('verification.resend.show') }}"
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

    <form class="mt-6 space-y-5" wire:submit="register">
        <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Nickname</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    type="text"
                    wire:model="nickname"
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

        <div class="grid gap-4 md:grid-cols-[12rem_minmax(0,1fr)]">
            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Phone Prefix</span>
                <select
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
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
            </label>

            <label class="block text-sm">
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

        <div class="rounded border border-stone-700 bg-stone-950/70 p-3 text-sm text-stone-400">
            CAPTCHA will be connected before public registration is enabled for production traffic.
        </div>

        <label class="flex gap-3 rounded border border-stone-700 bg-stone-950/70 p-3 text-sm text-stone-300">
            <input
                class="mt-1 rounded border-stone-600 bg-stone-950 text-amber-400 focus:ring-amber-300"
                type="checkbox"
                wire:model="acceptedServerRules"
            >
            <span>
                I agree to the
                <a
                    class="font-semibold text-amber-300 underline hover:text-amber-200"
                    href="{{ route('server.rules') }}"
                >
                    Server Rules
                </a>.
                @if ($serverRulesAgreement !== null)
                    <span class="text-stone-500">Version {{ $serverRulesAgreement->version }}.</span>
                @endif
                Future versions may open these rules in a modal window.
                @error('accepted_server_rules')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </span>
        </label>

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
</div>
