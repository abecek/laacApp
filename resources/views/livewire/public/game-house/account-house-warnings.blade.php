@use('Carbon\CarbonInterval')

<div>
    @if ($houses->isNotEmpty())
        <aside role="status" class="space-y-2 rounded border border-amber-500/40 bg-amber-950/30 p-4 text-amber-200">
            <h2 class="font-semibold">{{ __('House ownership warnings') }}</h2>
            <ul class="space-y-2 text-sm">
                @foreach ($houses as $house)
                    <li>
                        <a class="font-semibold underline"
                            href="{{ public_route('houses.show', ['houseId' => $house->id]) }}#house-rent">{{ $house->name }}</a>
                        @if ($house->owner_character_name !== null)
                            <span class="text-xs font-normal">({{ $house->owner_character_name }})</span>
                        @endif
                        @php
                            $bill = $house->activeRentBill;
                        @endphp
                        @if ($rentEnabled && $bill !== null && in_array($bill->state, ['overdue', 'review', 'awaiting_repossession'], true))
                            @php
                                $locale = app()->getLocale();
                                $protectionDuration = CarbonInterval::seconds($bill->grace_seconds)->cascade()
                                    ->locale($locale === 'br' ? 'pt_BR' : $locale)
                                    ->forHumans();
                            @endphp
                            <x-house.rent-status :$house />
                            <p class="mt-1 text-xs">
                                {{ __('Remaining attempts before the limit: :remaining of :limit.', [
                                    'remaining' => $bill->getRemainingAutomaticAttempts(),
                                    'limit' => $bill->maximum_attempts,
                                ]) }}
                                @if ($house->owner_kind === 'guild' || $house->guild_external_id !== null)
                                    {{ __('If rent stays unpaid, an administrator reviews the guild house once the attempt limit is reached and payment protection ends (:duration).', ['duration' => $protectionDuration]) }}
                                @else
                                    {{ __('If rent stays unpaid, the house becomes available again once the attempt limit is reached and payment protection ends (:duration).', ['duration' => $protectionDuration]) }}
                                @endif
                            </p>
                        @endif
                        @if ($guildPremiumCases->has($house->id))
                            <x-house.guild-premium-status :case="$guildPremiumCases->get($house->id)" />
                        @endif
                        @foreach ($house->possessionCases->where('reason', 'premium') as $case)
                            <p>{{ __('Premium has expired. Renew it before :date UTC to keep this house.', [
                                'date' => gmdate('Y-m-d H:i', $case->protected_until),
                            ]) }}</p>
                        @endforeach
                    </li>
                @endforeach
            </ul>
        </aside>
    @endif
</div>
