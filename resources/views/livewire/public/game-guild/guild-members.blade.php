<section wire:poll.10s.visible class="min-w-0 space-y-5">
    <h2 class="text-xl font-semibold wrap-anywhere text-amber-100">{{ $guild->name }}</h2>
    <p class="rounded-lg border border-amber-700/50 bg-amber-950/20 p-4 text-sm text-amber-200">
        {{ (config('game-guilds.write_backend') === 'bridge'
                    ? __('Changes complete after game confirmation. Online characters do not need to log out.')
                    : __('The target character must be logged out. Changes complete after game confirmation.')) }}
    </p>
    @unless (config('game-bridge.enabled'))
        <p class="text-sm text-stone-400">{{ __('Game bridge is disabled.') }}</p>
    @endunless
    <label class="block text-sm text-stone-300">{{ __('Per page') }}
        <select wire:model.live="perPage" class="ml-2 min-h-11 rounded border border-stone-600 bg-stone-950 p-2">
            @foreach ([25, 50, 100] as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach
        </select>
    </label>
    <div class="overflow-x-auto rounded-lg border border-stone-700">
        <table class="w-full text-left text-sm">
            <thead class="bg-stone-950 text-stone-400"><tr>
                @foreach (['Character', 'Rank', 'Vocation', 'Level'] as $label)
                    <th class="p-3">{{ __($label) }}</th>
                @endforeach
                <th class="p-3"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr></thead>
            <tbody class="divide-y divide-stone-700 text-stone-200">
                @forelse ($members as $member)
                    <tr wire:key="managed-member-{{ $member->id }}">
                        <td class="p-3 wrap-anywhere">{{ $member->name }}</td>
                        <td class="p-3 wrap-anywhere">{{ $member->rank }}</td>
                        <td class="p-3 wrap-anywhere">{{ $member->vocation }}</td>
                        <td class="p-3 tabular-nums">{{ $member->level }}</td>
                        <td class="min-w-48 p-3">
                            @if ($guild->name_hold_operation_id !== null)
                                <span class="text-stone-500">—</span>
                            @elseif ($member->processing)
                                <p class="text-amber-200">{{ __('Guild operation in progress.') }}</p>
                            @elseif (count($member->actions) > 0 && config('game-bridge.enabled'))
                                <details name="guild-member-actions" class="relative" x-data
                                    x-on:click.outside="$el.open = false"
                                    x-on:keydown.escape.stop="$el.open = false;
                                        $el.querySelector('summary').focus()">
                                    <summary class="mx-auto grid size-11 cursor-pointer list-none
                                        place-items-center rounded text-stone-400 transition
                                        hover:bg-stone-800 hover:text-amber-200
                                        focus-visible:outline-2 focus-visible:outline-amber-400
                                        [&::-webkit-details-marker]:hidden"
                                        aria-label="{{ __('Actions for :character', ['character' => $member->name]) }}">
                                        <svg class="size-5" aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                                            <path d="M5 6h14M5 12h14M5 18h14" />
                                        </svg>
                                    </summary>
                                    <ul class="mt-1 rounded-lg border border-stone-600 bg-stone-950 p-2
                                        text-left shadow-lg shadow-black/40">
                                        @foreach ($member->actions as $action)
                                            <li><button type="button" class="flex min-h-11 w-full items-center rounded
                                                px-3 py-2 text-left text-sm text-stone-200 hover:bg-stone-800
                                                focus-visible:outline-amber-300"
                                                x-on:click="$el.closest('details').open = false"
                                                wire:click="$dispatch('open-guild-member-change', {
                                                    guildId: {{ $guild->id }}, targetId: {{ $member->id }},
                                                    action: '{{ $action }}'
                                                })">
                                                {{ app(\App\Application\GameGuild\GuildMemberMessages::class)
                                                    ->label(\App\Domain\GameGuild\GuildMemberAction::from($action)) }}
                                            </button></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @elseif ($member->ownLeader)
                                <p class="text-xs text-stone-400">
                                    {{ __('The guild leader must transfer leadership before leaving.') }}
                                </p>
                            @else
                                <span class="text-stone-500">—</span>
                            @endif
                            @if ($member->result !== null)
                                <p class="mt-2 text-xs wrap-anywhere text-stone-400">{{ $member->result }}</p>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-4 text-stone-400">{{ __('No members available.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $members->onEachSide(1)->links() }}
    <livewire:public.game-guild.guild-member-change-form />
</section>
