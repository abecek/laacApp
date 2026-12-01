@props(['shortDescriptionMaximumLength', 'descriptionMaximumLength'])

<div class="space-y-4">
    <label class="block space-y-2 text-sm text-laac-body">
        <span>{{ __('Short description') }}</span>
        <input wire:model="shortDescription" maxlength="{{ $shortDescriptionMaximumLength }}"
            class="laac-field w-full">
        <span class="block text-xs text-laac-muted">
            {{ __('Shown on guild listings. Maximum :maximum characters.', [
                'maximum' => $shortDescriptionMaximumLength,
            ]) }}
        </span>
    </label>
    <label class="block space-y-2 text-sm text-laac-body">
        <span>{{ __('Description') }}</span>
        <textarea wire:model="description" rows="5" maxlength="{{ $descriptionMaximumLength }}"
            class="laac-field w-full"></textarea>
        <span class="block text-xs text-laac-muted">
            {{ __('Shown on the guild profile. Maximum :maximum characters.', [
                'maximum' => $descriptionMaximumLength,
            ]) }}
        </span>
    </label>
</div>
