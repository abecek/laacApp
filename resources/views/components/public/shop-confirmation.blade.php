@props(['product', 'characters', 'currency', 'price', 'quantity', 'open'])

<x-forms.confirmation-dialog model="confirmationOpen" :open="$open" close-action="closeConfirmation"
    submit-action="confirm" title-id="shop-confirmation-title">
    <x-slot:title>{{ __('Confirm purchase') }}</x-slot:title>
    <x-slot:confirmLabel>{{ __('Confirm purchase') }}</x-slot:confirmLabel>
    @if ($product)
        @php($units = max(1, min(20, $quantity ?? 1)))
        <div class="space-y-3">
            <p class="text-lg font-semibold">{{ $product->name }}</p>
            @if ($product->type->isRepeatable())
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
                <p class="text-sm text-laac-muted">
                    @php($town = app(\App\Application\ItemShop\ShopDestination::class)
                        ->getLabel((int) config('item-shop.town_id')))
                    {{ __('Delivery depot: :town', ['town' => $town]) }}
                </p>
            @elseif (! $product->type->requiresCharacter())
                <p>{{ __('Premium days: :days', ['days' => $product->definition['days'] * $units]) }}</p>
                <p class="text-sm text-laac-muted">{{ __('Premium Time is applied to your linked game account.') }}</p>
            @endif
            @if ($product->type->requiresCharacter())
                <label class="block">
                    <span class="laac-field-label">{{ __('Recipient character') }}</span>
                    <select wire:model="character" class="laac-field mt-1 block w-full" required>
                        <option value="">{{ __('Choose a character') }}</option>
                        @foreach ($characters as $character)
                            <option value="{{ $character->id }}">{{ $character->name }}</option>
                        @endforeach
                    </select>
                </label>
                @error('character') <p class="laac-field-error" role="alert">{{ $message }}</p> @enderror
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
