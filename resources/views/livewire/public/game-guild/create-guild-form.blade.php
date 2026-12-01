<div class="min-w-0 space-y-5" @if ($pending) wire:poll.3s="poll" @endif>
    <div class="laac-note text-sm leading-6">
        <p>{{ __('Minimum leader level') }}: {{ $minimumLevel }}</p>
        <p>{{ __('Premium required') }}: {{ $premiumRequired ? __('Yes') : __('No') }}</p>
        <p>{{ __($runtimeEnabled ? 'The selected leader must be without a guild.'
            : 'The selected leader must be offline and without a guild.') }}</p>
    </div>
    <form wire:submit="submit" novalidate class="space-y-5">
        <label class="block space-y-2 text-sm text-laac-body">
            <span>{{ __('Guild name') }}</span>
            <input wire:model="name" class="laac-field w-full">
        </label>
        <x-guild.description-fields :$shortDescriptionMaximumLength :$descriptionMaximumLength />
        <fieldset class="space-y-3">
            <legend class="mb-3 text-sm font-semibold text-laac-strong">{{ __('Select guild leader') }}</legend>
            @forelse ($characters as $character)
                <label class="flex min-h-14 cursor-pointer items-center gap-3 rounded border border-laac-border p-3">
                    <input type="radio" wire:model="characterId" value="{{ $character->id }}"
                        class="size-4 accent-laac-accent-strong" @disabled($character->level < $minimumLevel)>
                    <span class="min-w-0 text-sm text-laac-strong">
                        <strong class="wrap-anywhere">{{ $character->name }}</strong>
                        <span class="block text-laac-muted">{{ $character->vocation_name }} ·
                            {{ __('Level :level', ['level' => $character->level]) }}</span>
                    </span>
                </label>
            @empty
                <p role="status" class="text-sm text-laac-accent-text">
                    {{ __('You have no available characters without a guild.') }}
                </p>
            @endforelse
        </fieldset>
        @if ($runtimeUnavailable !== null)
            <p role="status" class="text-sm text-laac-accent-text">{{ __($runtimeUnavailable) }}</p>
        @endif
        <x-guild.feedback :$statusMessage />
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ public_route('account.dashboard') }}" class="laac-link inline-flex min-h-11 items-center text-sm font-medium">
                {{ __('Back') }}
            </a>
            <x-forms.primary-button wire:loading.attr="disabled"
                :disabled="$statusMessage !== null || $characters->isEmpty() || $runtimeUnavailable !== null">
                {{ __('Create guild') }}
            </x-forms.primary-button>
        </div>
    </form>
</div>
