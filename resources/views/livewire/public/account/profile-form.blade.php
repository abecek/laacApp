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
        <div class="mb-4 laac-feedback laac-state-success p-4 text-sm">
            {{ __($statusMessage) }}
        </div>
    @endif

    <div class="grid gap-4 md:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
        <div class="laac-panel min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-laac-dim">{{ __('Nickname') }}</p>
            <p class="mt-2 break-words text-sm font-semibold text-laac-text">{{ $user->nickname }}</p>
        </div>
        <div class="laac-panel min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-laac-dim">{{ __('Email') }}</p>
            <p class="mt-2 break-words text-sm font-semibold text-laac-text [overflow-wrap:anywhere]">
                {{ $user->email }}
            </p>
        </div>
    </div>

    <form class="mt-6 space-y-5" wire:submit="save">
        <div class="laac-panel laac-panel--inset p-3 text-sm text-laac-muted">
            {{ __('Nickname and email are account identity fields and cannot be changed from this profile form.') }}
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
                    {{ __('Country suggests a prefix only when no phone number is saved. You can choose another prefix.') }}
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

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a
                class="laac-link text-sm font-medium"
                href="{{ public_route('account.dashboard') }}"
            >
                {{ __('Back') }}
            </a>

            <div class="flex items-center gap-3 sm:justify-end">
                <button
                    class="laac-button"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="save"
                >
                    {{ __('Save Profile') }}
                </button>

                <span class="text-sm text-laac-muted" wire:loading wire:target="save">
                    {{ __('Saving profile...') }}
                </span>
            </div>
        </div>
    </form>
</div>
