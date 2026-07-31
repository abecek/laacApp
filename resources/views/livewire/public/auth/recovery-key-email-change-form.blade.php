<div>
    @if ($statusMessage !== null)
        <div class="mb-4 rounded border border-emerald-800 bg-emerald-950/30 p-4 text-sm text-emerald-100">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="mb-4 rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $errorMessage }}
        </div>
    @endif

    <form class="mt-6 space-y-5" wire:submit="submit" novalidate>
        <label class="block text-sm">
            <span class="font-semibold text-stone-200">Recovery key</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 font-mono text-stone-100
                    outline-none transition focus:border-amber-300"
                type="text"
                wire:model="recoveryKey"
                autocomplete="off"
                autocapitalize="characters"
                spellcheck="false"
                required
                minlength="{{ \App\Application\Account\RecoveryKeyFormat::MAX_LENGTH }}"
                maxlength="{{ \App\Application\Account\RecoveryKeyFormat::MAX_LENGTH }}"
                pattern="{{ \App\Application\Account\RecoveryKeyFormat::HTML_PATTERN }}"
                placeholder="{{ \App\Application\Account\RecoveryKeyFormat::PLACEHOLDER }}"
            >
            @error('recoveryKey')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <label class="block text-sm">
            <span class="font-semibold text-stone-200">New email</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                type="email"
                wire:model="newEmail"
                autocomplete="email"
            >
            @error('newEmail')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <label class="block text-sm">
            <span class="font-semibold text-stone-200">Confirm new email</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                type="email"
                wire:model="newEmailConfirmation"
                autocomplete="email"
            >
            @error('newEmailConfirmation')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <x-human-challenge :purpose="\App\Domain\Security\HumanChallengePurpose::RecoveryKeyEmailChange" livewire />

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a class="text-sm font-medium text-amber-300 transition hover:text-amber-200" href="{{ public_route('login.show') }}">
                Back
            </a>

            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                    transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="submit"
            >
                Change email address
            </button>
        </div>
    </form>
</div>
