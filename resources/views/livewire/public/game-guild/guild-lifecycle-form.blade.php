<section class="space-y-4 laac-panel laac-panel--outline" x-data>
    <h3 class="text-lg font-semibold text-laac-accent-heading">{{ __('Guild leadership and dissolution') }}</h3>
    <x-guild.feedback :$statusMessage />
    @if ($pending)
        <div class="laac-feedback laac-state-warning space-y-2 text-sm"
            wire:poll.10s>
            <p>{{ $pending->action === 'dissolve' ? __('Dissolution pending') : __('Leadership change pending') }}</p>
            @if ($pending->action === 'dissolve' && $pending->due_at)
                <p>{{ __('Scheduled for') }}: {{ $pending->due_at->utc()->format('Y-m-d H:i') }} UTC</p>
                <p>{{ __('New recruitment, rank changes and leadership transfers are unavailable. Members may leave.') }}</p>
                @if ($leader && $pending->state === 'waiting' && $pending->bridge_operation_id === null)
                    <x-forms.primary-button type="button" wire:click="cancelDissolution"
                        wire:loading.attr="disabled" variant="secondary">{{ __('Cancel dissolution') }}</x-forms.primary-button>
                @endif
            @endif
            @if ($pending->result_code)
                <p>{{ app(\App\Application\GameGuild\ViewModels\GuildLifecycleMessages::class)->result($pending->result_code) }}</p>
            @endif
        </div>
    @elseif ($latest && $latest->result_code)
        <p class="text-sm text-laac-accent-text">
            {{ app(\App\Application\GameGuild\ViewModels\GuildLifecycleMessages::class)->result($latest->result_code) }}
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
        class="laac-dialog laac-dialog--form">
        <form wire:submit="submit" novalidate class="space-y-4">
            <h3 id="guild-lifecycle-title" class="laac-dialog-title">
                {{ $action === 'transfer' ? __('Transfer leadership') : __('Dissolve guild') }}
            </h3>
            @if ($action === 'transfer')
                <p class="text-sm text-laac-accent-text">
                    {{ (config('game-guilds.write_backend') === 'bridge'
                    ? __('The selected vice-leader becomes leader. You become a vice-leader. Neither character needs to log out.')
                    : __('The selected vice-leader becomes leader. You become a vice-leader. Both characters must be offline.')) }}
                </p>
                <label class="block space-y-2 text-sm text-laac-body">
                    <span>{{ __('New leader') }}</span>
                    <select wire:model="targetId" class="laac-field w-full">
                        <option value="">{{ __('Select character') }}</option>
                        @foreach ($choices as $candidate)
                            <option value="{{ $candidate['id'] }}">{{ $candidate['name'] }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                <p class="rounded border border-laac-accent-border-muted/50 bg-laac-accent-surface/20 p-3 text-sm text-laac-accent-text">
                    {{ __('Dissolution is scheduled after :hours hours and removes all :count members from the guild.',
                        ['hours' => $delayHours, 'count' => $memberCount]) }}
                    {{ __('You or an administrator may cancel before execution is sent to the game.') }}
                </p>
            @endif
            <label class="block space-y-2 text-sm text-laac-body">
                <span>{{ __('Current password') }}</span>
                <input type="password" wire:model="password" autocomplete="current-password"
                    class="laac-field w-full">
            </label>
            @if ($twoFactor)
                <label class="block space-y-2 text-sm text-laac-body">
                    <span>{{ __('Two-factor code') }}</span>
                    <input type="text" wire:model="code" autocomplete="one-time-code"
                        class="laac-field w-full">
                </label>
            @endif
            <label class="flex items-start gap-3 text-sm text-laac-body">
                <input type="checkbox" wire:model="confirmed" class="mt-1 size-5 shrink-0">
                <span>{{ __('I confirm this guild lifecycle change.') }}</span>
            </label>
            <x-guild.feedback />
            <div class="flex flex-wrap justify-end gap-3">
                <x-forms.primary-button type="button" wire:click="close" variant="secondary">{{ __('Close') }}</x-forms.primary-button>
                <x-forms.primary-button wire:loading.attr="disabled">{{ __('Confirm') }}</x-forms.primary-button>
            </div>
        </form>
    </dialog>
</section>
