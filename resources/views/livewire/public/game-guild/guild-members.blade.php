<section wire:poll.10s.visible class="min-w-0 space-y-5">
    <h2 class="text-xl font-semibold wrap-anywhere text-laac-accent-heading">{{ $guild->name }}</h2>
    <p class="laac-note text-sm">
        {{ (config('game-guilds.write_backend') === 'bridge'
                    ? __('Changes complete after game confirmation. Online characters do not need to log out.')
                    : __('The target character must be logged out. Changes complete after game confirmation.')) }}
    </p>
    @unless (config('game-bridge.enabled'))
        <p class="text-sm text-laac-muted">{{ __('Game bridge is disabled.') }}</p>
    @endunless
    <label class="block text-sm text-laac-body">{{ __('Per page') }}
        <select wire:model.live="perPage" class="laac-field ml-2 p-2">
            @foreach ([25, 50, 100] as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach
        </select>
    </label>
    <div class="laac-table-frame theme-scrollbar">
        <table class="laac-table w-full text-left text-sm">
            <thead><tr>
                @foreach (['Character', 'Rank', 'Vocation', 'Level'] as $label)
                    <th class="p-3">{{ __($label) }}</th>
                @endforeach
                <th class="p-3"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr></thead>
            <tbody class="divide-y divide-laac-border text-laac-strong">
                @forelse ($members as $member)
                    <tr wire:key="managed-member-{{ $member->id }}">
                        <td class="p-3 wrap-anywhere">{{ $member->name }}</td>
                        <td class="p-3 wrap-anywhere">{{ $member->rank }}</td>
                        <td class="p-3 wrap-anywhere">{{ $member->vocation }}</td>
                        <td class="p-3 tabular-nums">{{ $member->level }}</td>
                        <td class="min-w-48 p-3">
                            @if ($guild->name_hold_operation_id !== null)
                                <span class="text-laac-dim">—</span>
                            @elseif ($member->processing)
                                <p class="text-laac-accent-text">{{ __('Guild operation in progress.') }}</p>
                            @elseif (count($member->actions) > 0 && config('game-bridge.enabled'))
                                <details name="guild-member-actions" class="relative" x-data
                                    x-on:click.outside="$el.open = false"
                                    x-on:keydown.escape.stop="$el.open = false;
                                        $el.querySelector('summary').focus()">
                                    <summary class="mx-auto grid size-11 cursor-pointer list-none
                                        place-items-center rounded text-laac-muted transition
                                        hover:bg-laac-raised hover:text-laac-accent-text
                                        focus-visible:outline-2 focus-visible:outline-laac-accent-strong
                                        [&::-webkit-details-marker]:hidden"
                                        aria-label="{{ __('Actions for :character', ['character' => $member->name]) }}">
                                        <svg class="size-5" aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                                            <path d="M5 6h14M5 12h14M5 18h14" />
                                        </svg>
                                    </summary>
                                    <ul class="mt-1 rounded-lg border border-laac-border-strong bg-laac-canvas p-2
                                        text-left shadow-lg shadow-laac-shadow/40">
                                        @foreach ($member->actions as $action)
                                            <li><button type="button" class="flex min-h-11 w-full items-center rounded
                                                px-3 py-2 text-left text-sm text-laac-strong hover:bg-laac-raised
                                                focus-visible:outline-laac-accent"
                                                x-on:click="$el.closest('details').open = false"
                                                wire:click="$dispatch('open-guild-member-change', {
                                                    guildId: {{ $guild->id }}, targetId: {{ $member->id }},
                                                    action: '{{ $action }}'
                                                })">
                                                {{ app(\App\Application\GameGuild\ViewModels\GuildMemberMessages::class)
                                                    ->label(\App\Domain\GameGuild\GuildMemberAction::from($action)) }}
                                            </button></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @elseif ($member->ownLeader)
                                <p class="text-xs text-laac-muted">
                                    {{ __('The guild leader must transfer leadership before leaving.') }}
                                </p>
                            @else
                                <span class="text-laac-dim">—</span>
                            @endif
                            @if ($member->result !== null)
                                <p class="mt-2 text-xs wrap-anywhere text-laac-muted">{{ $member->result }}</p>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-4 text-laac-muted">{{ __('No members available.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $members->onEachSide(1)->links() }}
    <livewire:public.game-guild.guild-member-change-form />
</section>
