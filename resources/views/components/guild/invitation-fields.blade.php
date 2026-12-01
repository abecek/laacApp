@props(['options', 'modal', 'targetCharacterName'])

<label class="block space-y-2 text-sm text-laac-body">
    <span>{{ __('Invite as') }}</span>
    <select wire:model="inviterCharacterId" class="laac-field w-full">
        <option value="">{{ __('Select character') }}</option>
        @foreach ($options as $option)
            <option value="{{ $option->characterId }}">
                {{ $option->characterName }}{{ $modal ? ' — '.$option->guildName : '' }}
            </option>
        @endforeach
    </select>
</label>
@if ($modal)
    <div class="space-y-2 text-sm text-laac-body">
        <p>{{ __('Character name') }}</p>
        <p class="font-semibold wrap-anywhere text-laac-accent-text">{{ $targetCharacterName }}</p>
    </div>
@else
    <label class="block space-y-2 text-sm text-laac-body">
        <span>{{ __('Character name') }}</span>
        <input wire:model="characterName" maxlength="255"
            class="laac-field w-full">
    </label>
@endif
<label class="block space-y-2 text-sm text-laac-body">
    <span>{{ __('Message') }}</span>
    <textarea wire:model="message" rows="3" maxlength="2000"
        class="laac-field w-full"></textarea>
</label>
