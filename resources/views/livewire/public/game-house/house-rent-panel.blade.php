<div id="house-rent" class="space-y-4" @if ($paymentThrottled || $house?->activeRentBill?->pending_command_id !== null) wire:poll.5s="$refresh" @endif>
    @if ($premiumUntil !== null)
        <p role="status" class="rounded border border-amber-500/40 bg-amber-950/30 p-4 text-sm text-amber-200">
            {{ __('Premium has expired. Renew it before :date UTC to keep this house.', [
                'date' => gmdate('Y-m-d H:i', $premiumUntil),
            ]) }}
        </p>
    @endif
    @if ($guildPremiumCase !== null)
        <div class="rounded border border-amber-500/40 bg-amber-950/30 p-4 text-sm text-amber-200">
            <x-house.guild-premium-status :case="$guildPremiumCase" />
        </div>
    @endif
    @if ($house !== null && ! $isPayer)
        <div class="rounded border border-stone-700 p-4 text-sm">
            <x-house.guild-rent-status :$house />
        </div>
    @elseif ($house !== null && ($house->next_rent_at !== null || $house->activeRentBill !== null))
        <div class="space-y-2">
            <div class="space-y-2 rounded border border-stone-700 p-4 text-sm">
                <x-house.rent-status :$house show-protection-tooltip />
                @if ($rentFeedback === 'Rent payment is awaiting game confirmation.' && $house->activeRentBill === null)
                    <p role="status">{{ __('Rent payment confirmed.') }}</p>
                @elseif ($paymentThrottled)
                    <p role="status">{{ __($paymentCooldownMessage) }}</p>
                @elseif ($rentFeedback !== null && ($rentFeedback !== 'Rent payment is awaiting game confirmation.'
                    || $house->activeRentBill?->pending_command_id !== null))
                    <p role="status">{{ __($rentFeedback) }}</p>
                @endif
            </div>
            @if ($canPay)
                <div class="flex justify-end">
                    <x-forms.primary-button type="button" wire:click="payOverdueRent"
                        :disabled="$paymentThrottled" wire:loading.attr="disabled">
                        {{ __('Pay overdue rent') }}
                    </x-forms.primary-button>
                </div>
            @endif
        </div>
    @endif
</div>
