@php
    /** @var \App\Models\User $user */
    /** @var array<string, string> $countryOptions */
    /** @var array<string, string> $filteredCountryOptions */
    /** @var array<string, string> $genderOptions */
    /** @var array<string, string> $phoneCountryCodeOptions */
    /** @var string $countrySearch */
    /** @var string $selectedCountryCode */
    /** @var string $selectedCountryLabel */
    /** @var string|null $statusMessage */
@endphp

<div>
    @if ($statusMessage !== null)
        <div class="mb-4 rounded border border-emerald-700 bg-emerald-950/40 p-4 text-sm text-emerald-100">
            {{ $statusMessage }}
        </div>
    @endif

    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-stone-500">Nickname</p>
            <p class="mt-2 text-sm font-semibold text-stone-100">{{ $user->nickname }}</p>
        </div>
        <div class="rounded border border-stone-700 bg-stone-900/80 p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-stone-500">Email</p>
            <p class="mt-2 text-sm font-semibold text-stone-100">{{ $user->email }}</p>
        </div>
    </div>

    <form class="mt-6 space-y-5" wire:submit="save">
        <div class="rounded border border-stone-700 bg-stone-950/70 p-3 text-sm text-stone-400">
            Nickname and email are account identity fields and cannot be changed from this profile form.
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

        <div class="flex items-center gap-3">
            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="save"
            >
                Save Profile
            </button>

            <span class="text-sm text-stone-400" wire:loading wire:target="save">
                Saving profile...
            </span>
        </div>
    </form>
</div>
