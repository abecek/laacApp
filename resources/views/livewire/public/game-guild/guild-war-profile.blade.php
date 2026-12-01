<div class="min-w-0 space-y-5">
    <x-guild.war-card :$card :show-details-link="false" />
    @if ($card->outcome === 'unverified')
        <p class="text-sm leading-6 text-laac-muted">
            {{ __('Scores use available recorded war kills. Historical completeness and an official winner are not guaranteed.') }}
        </p>
    @endif
    <div class="laac-table-frame theme-scrollbar">
        <table class="laac-table min-w-full divide-y divide-laac-border text-left text-sm">
            <thead class="text-xs uppercase">
                <tr>
                    <th scope="col">{{ __('Time (UTC)') }}</th>
                    <th scope="col">{{ __('Killer') }}</th>
                    <th scope="col">{{ __('Victim') }}</th>
                    <th scope="col">{{ __('Frag for') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-laac-border-soft text-laac-strong">
                @forelse ($kills as $kill)
                    <tr>
                        <td class="tabular-nums">
                            <time datetime="{{ gmdate('Y-m-d\TH:i:s\Z', (int) $kill->occurred_at) }}">
                                {{ gmdate('Y-m-d H:i:s', (int) $kill->occurred_at) }}
                            </time>
                        </td>
                        @foreach (['killer', 'target'] as $participant)
                            <td>
                                @if (isset($characters[$kill->data[$participant]]))
                                    <a href="{{ public_route('characters.show', ['characterName' => $characters[$kill->data[$participant]]]) }}"
                                        class="underline decoration-laac-dim underline-offset-2 hover:text-laac-accent
                                            focus-visible:outline-2 focus-visible:outline-laac-accent">
                                        {{ $kill->data[$participant] }}
                                    </a>
                                @else
                                    {{ $kill->data[$participant] }}
                                @endif
                            </td>
                        @endforeach
                        <td>
                            @php($creditedGuild = $creditedGuilds[$kill->guild_id] ?? null)
                            @if ($creditedGuild !== null && $creditedGuild['url'] !== null)
                                <a href="{{ $creditedGuild['url'] }}"
                                    class="underline decoration-laac-dim underline-offset-2 hover:text-laac-accent
                                        focus-visible:outline-2 focus-visible:outline-laac-accent">
                                    {{ $creditedGuild['name'] }}
                                </a>
                            @else
                                {{ $creditedGuild['name'] ?? __('Unavailable') }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-laac-muted">{{ __('No recorded war kills.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $kills->onEachSide(1)->links() }}
</div>
