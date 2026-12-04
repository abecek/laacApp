@props(['product', 'characters', 'currency', 'price', 'quantity', 'open', 'previewSex' => null,
    'deliveryTown' => null, 'useCharacterTown' => false, 'characterSelected' => false, 'recipientIssue' => null])

<x-forms.confirmation-dialog model="confirmationOpen" :open="$open" close-action="closeConfirmation"
    submit-action="confirm" title-id="shop-confirmation-title">
    <x-slot:title>{{ __('Confirm purchase') }}</x-slot:title>
    <x-slot:confirmLabel>{{ __('Confirm purchase') }}</x-slot:confirmLabel>
    @if ($product)
        @php($units = max(1, min(20, $quantity ?? 1)))
        <div class="space-y-3">
            <div class="flex items-start gap-3">
                @if ($product->type->isCosmetic())
                    <x-public.shop-sprite :product="$product" :sex="$previewSex" large />
                @endif
                <p class="text-lg font-semibold">{{ $product->name }}</p>
            </div>
            @if (config('item-shop.delivery_backend') === 'globalevent')
                <p class="text-sm text-laac-muted">{{ __('One parcel will be sent to the selected depot, even if the character is offline.') }}</p>
            @elseif ($product->type->isRepeatable())
                <label class="block">
                    <span class="laac-field-label">{{ __('Offer quantity') }}</span>
                    <input type="number" wire:model.live.debounce.300ms="quantity" min="1" max="20"
                        class="laac-field mt-1 block w-full">
                </label>
                @error('quantity') <p class="laac-field-error" role="alert">{{ $message }}</p> @enderror
            @endif
            @if ($product->type->isParcel())
                <ul class="space-y-1">
                    @foreach ($product->definition['items'] ?? [] as $item)
                        <li>{{ number_format($item['count'] * $units) }} × {{ $item['name'] }}</li>
                    @endforeach
                </ul>
            @elseif (! $product->type->requiresCharacter())
                <p>{{ __('Premium days: :days', ['days' => $product->definition['days'] * $units]) }}</p>
                <p class="text-sm text-laac-muted">{{ __('Premium Time is applied to your linked game account.') }}</p>
            @endif
            @if ($product->type->requiresCharacter())
                <label class="block">
                    <span class="laac-field-label">{{ __('Recipient character') }}</span>
                    <select wire:model.live="character" class="laac-field mt-1 block w-full" required>
                        <option value="">{{ __('Choose a character') }}</option>
                        @foreach ($characters as $character)
                            <option value="{{ $character->id }}">{{ $character->name }}</option>
                        @endforeach
                    </select>
                </label>
                @error('character')
                    <p class="laac-field-error" role="alert">{{ $message }}</p>
                @else
                    @if ($recipientIssue !== null)
                        <p class="laac-field-error" role="alert">{{ $recipientIssue }}</p>
                    @endif
                @enderror
            @endif
            @if ($deliveryTown !== null)
                <p class="text-sm text-laac-muted" role="status">
                    {{ __('Delivery depot: :town', ['town' => $deliveryTown]) }}
                </p>
            @elseif ($useCharacterTown && $recipientIssue === null && !$errors->has('character'))
                <p class="text-sm text-laac-muted" role="status">
                    {{ !$characterSelected
                        ? __('Select a character to see the delivery depot.')
                        : __('The selected character’s home town could not be determined.') }}
                </p>
            @endif
            <p class="font-semibold">
                {{ __('Total') }} · {{ number_format($price * $units) }} {{ $currency }}
            </p>
        </div>
    @endif
    @foreach (['checkout', 'points'] as $field)
        @error($field) <p class="laac-field-error" role="alert">{{ $message }}</p> @enderror
    @endforeach
</x-forms.confirmation-dialog>
