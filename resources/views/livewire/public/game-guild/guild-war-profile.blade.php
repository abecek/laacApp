<div class="min-w-0 space-y-5">
    <x-guild.war-card :$card :show-details-link="false" />
    @if ($card->outcome === 'unverified')
        <p class="text-sm leading-6 text-stone-400">
            {{ __('Scores use available recorded war kills. Historical completeness and an official winner are not guaranteed.') }}
        </p>
    @endif
    <div class="overflow-x-auto rounded border border-stone-700 bg-stone-900/80">
        <table class="min-w-full divide-y divide-stone-700 text-left text-sm">
            <thead class="text-xs uppercase text-stone-400">
                <tr>
                    <th class="px-4 py-3" scope="col">{{ __('Time (UTC)') }}</th>
                    <th class="px-4 py-3" scope="col">{{ __('Killer') }}</th>
                    <th class="px-4 py-3" scope="col">{{ __('Victim') }}</th>
                    <th class="px-4 py-3" scope="col">{{ __('Frag for') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-800 text-stone-200">
                @forelse ($kills as $kill)
                    <tr>
                        <td class="px-4 py-3 tabular-nums">
                            <time datetime="{{ gmdate('Y-m-d\TH:i:s\Z', (int) $kill->occurred_at) }}">
                                {{ gmdate('Y-m-d H:i:s', (int) $kill->occurred_at) }}
                            </time>
                        </td>
                        @foreach (['killer', 'target'] as $participant)
                            <td class="px-4 py-3">
                                @if (isset($characters[$kill->data[$participant]]))
                                    <a href="{{ public_route('characters.show', ['characterName' => $characters[$kill->data[$participant]]]) }}"
                                        class="underline decoration-stone-500 underline-offset-2 hover:text-amber-300
                                            focus-visible:outline-2 focus-visible:outline-amber-300">
                                        {{ $kill->data[$participant] }}
                                    </a>
                                @else
                                    {{ $kill->data[$participant] }}
                                @endif
                            </td>
                        @endforeach
                        <td class="px-4 py-3">
                            @php($creditedGuild = $creditedGuilds[$kill->guild_id] ?? null)
                            @if ($creditedGuild !== null && $creditedGuild['url'] !== null)
                                <a href="{{ $creditedGuild['url'] }}"
                                    class="underline decoration-stone-500 underline-offset-2 hover:text-amber-300
                                        focus-visible:outline-2 focus-visible:outline-amber-300">
                                    {{ $creditedGuild['name'] }}
                                </a>
                            @else
                                {{ $creditedGuild['name'] ?? __('Unavailable') }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-3 text-stone-400">{{ __('No recorded war kills.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $kills->onEachSide(1)->links() }}
</div>
