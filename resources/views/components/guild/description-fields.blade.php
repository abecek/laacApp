@props(['shortDescriptionMaximumLength', 'descriptionMaximumLength'])

<div class="space-y-4">
    <label class="block space-y-2 text-sm text-stone-300">
        <span>{{ __('Short description') }}</span>
        <input wire:model="shortDescription" maxlength="{{ $shortDescriptionMaximumLength }}"
            class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
        <span class="block text-xs text-stone-400">
            {{ __('Shown on guild listings. Maximum :maximum characters.', [
                'maximum' => $shortDescriptionMaximumLength,
            ]) }}
        </span>
    </label>
    <label class="block space-y-2 text-sm text-stone-300">
        <span>{{ __('Description') }}</span>
        <textarea wire:model="description" rows="5" maxlength="{{ $descriptionMaximumLength }}"
            class="w-full rounded border border-stone-600 bg-stone-950 p-3"></textarea>
        <span class="block text-xs text-stone-400">
            {{ __('Shown on the guild profile. Maximum :maximum characters.', [
                'maximum' => $descriptionMaximumLength,
            ]) }}
        </span>
    </label>
</div>
