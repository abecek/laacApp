<section class="space-y-4 rounded-lg border border-stone-700 p-4" x-data>
    <h3 class="text-lg font-semibold text-amber-100">{{ __('Guild leadership and dissolution') }}</h3>
    <x-guild.feedback :$statusMessage />
    @if ($pending)
        <div class="space-y-2 rounded border border-amber-700/50 bg-amber-950/20 p-3 text-sm text-amber-200"
            wire:poll.10s>
            <p>{{ $pending->action === 'dissolve' ? __('Dissolution pending') : __('Leadership change pending') }}</p>
            @if ($pending->action === 'dissolve' && $pending->due_at)
                <p>{{ __('Scheduled for') }}: {{ $pending->due_at->utc()->format('Y-m-d H:i') }} UTC</p>
                <p>{{ __('New recruitment, rank changes and leadership transfers are unavailable. Members may leave.') }}</p>
                @if ($leader && $pending->state === 'waiting' && $pending->bridge_operation_id === null)
                    <x-forms.primary-button type="button" wire:click="cancelDissolution"
                        wire:loading.attr="disabled">{{ __('Cancel dissolution') }}</x-forms.primary-button>
                @endif
            @endif
            @if ($pending->result_code)
                <p>{{ app(\App\Application\GameGuild\GuildLifecycleMessages::class)->result($pending->result_code) }}</p>
            @endif
        </div>
    @elseif ($latest && $latest->result_code)
        <p class="text-sm text-amber-200">
            {{ app(\App\Application\GameGuild\GuildLifecycleMessages::class)->result($latest->result_code) }}
        </p>
    @endif
    @if ($leader && !$pending && config('game-guilds.lifecycle_enabled'))
        <div class="flex flex-wrap justify-end gap-3">
            <x-forms.primary-button type="button" wire:click="open('transfer')">
                {{ __('Transfer leadership') }}
            </x-forms.primary-button>
            <x-forms.primary-button type="button" wire:click="open('dissolve')">
                {{ __('Dissolve guild') }}
            </x-forms.primary-button>
        </div>
    @endif
    <dialog wire:ignore.self x-effect="$wire.action !== '' ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.close()" aria-labelledby="guild-lifecycle-title"
        class="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-xl
            border border-amber-700/50 bg-stone-900 p-5 text-stone-100 shadow-xl backdrop:bg-black/75 sm:p-6">
        <form wire:submit="submit" novalidate class="space-y-4">
            <h3 id="guild-lifecycle-title" class="text-xl font-semibold text-amber-100">
                {{ $action === 'transfer' ? __('Transfer leadership') : __('Dissolve guild') }}
            </h3>
            @if ($action === 'transfer')
                <p class="text-sm text-amber-200">
                    {{ (config('game-guilds.write_backend') === 'bridge'
                    ? __('The selected vice-leader becomes leader. You become a vice-leader. Neither character needs to log out.')
                    : __('The selected vice-leader becomes leader. You become a vice-leader. Both characters must be offline.')) }}
                </p>
                <label class="block space-y-2 text-sm text-stone-300">
                    <span>{{ __('New leader') }}</span>
                    <select wire:model="targetId" class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        <option value="">{{ __('Select character') }}</option>
                        @foreach ($choices as $candidate)
                            <option value="{{ $candidate['id'] }}">{{ $candidate['name'] }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                <p class="rounded border border-amber-700/50 bg-amber-950/20 p-3 text-sm text-amber-200">
                    {{ __('Dissolution is scheduled after :hours hours and removes all :count members from the guild.',
                        ['hours' => $delayHours, 'count' => $memberCount]) }}
                    {{ __('You or an administrator may cancel before execution is sent to the game.') }}
                </p>
            @endif
            <label class="block space-y-2 text-sm text-stone-300">
                <span>{{ __('Current password') }}</span>
                <input type="password" wire:model="password" autocomplete="current-password"
                    class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
            </label>
            @if ($twoFactor)
                <label class="block space-y-2 text-sm text-stone-300">
                    <span>{{ __('Two-factor code') }}</span>
                    <input type="text" wire:model="code" autocomplete="one-time-code"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                </label>
            @endif
            <label class="flex items-start gap-3 text-sm text-stone-300">
                <input type="checkbox" wire:model="confirmed" class="mt-1 size-5 shrink-0">
                <span>{{ __('I confirm this guild lifecycle change.') }}</span>
            </label>
            <x-guild.feedback />
            <div class="flex flex-wrap justify-end gap-3">
                <x-forms.primary-button type="button" wire:click="close">{{ __('Close') }}</x-forms.primary-button>
                <x-forms.primary-button wire:loading.attr="disabled">{{ __('Confirm') }}</x-forms.primary-button>
            </div>
        </form>
    </dialog>
</section>
