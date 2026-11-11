@props(['options', 'modal', 'targetCharacterName'])

<label class="block space-y-2 text-sm text-stone-300">
    <span>{{ __('Invite as') }}</span>
    <select wire:model="inviterCharacterId" class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
        <option value="">{{ __('Select character') }}</option>
        @foreach ($options as $option)
            <option value="{{ $option->characterId }}">
                {{ $option->characterName }}{{ $modal ? ' — '.$option->guildName : '' }}
            </option>
        @endforeach
    </select>
</label>
@if ($modal)
    <div class="space-y-2 text-sm text-stone-300">
        <p>{{ __('Character name') }}</p>
        <p class="font-semibold wrap-anywhere text-amber-200">{{ $targetCharacterName }}</p>
    </div>
@else
    <label class="block space-y-2 text-sm text-stone-300">
        <span>{{ __('Character name') }}</span>
        <input wire:model="characterName" maxlength="255"
            class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
    </label>
@endif
<label class="block space-y-2 text-sm text-stone-300">
    <span>{{ __('Message') }}</span>
    <textarea wire:model="message" rows="3" maxlength="2000"
        class="w-full rounded border border-stone-600 bg-stone-950 p-3"></textarea>
</label>
