@if ($history === null)
    <p class="rounded border border-stone-700 p-5 text-stone-300">
        {{ __('Death history is not available yet.') }}
    </p>
@elseif (count($history) === 0)
    <p class="rounded border border-stone-700 p-5 text-stone-300">{{ __('No recent deaths.') }}</p>
@else
    <div class="overflow-x-auto rounded border border-stone-700 bg-stone-900/80">
        <table class="min-w-full divide-y divide-stone-700 text-left text-sm">
            <thead class="text-xs uppercase text-stone-400">
                <tr>
                    <th class="px-4 py-3" scope="col">{{ __('Time (UTC)') }}</th>
                    @if ($showVictim)
                        <th class="px-4 py-3" scope="col">{{ __('Character') }}</th>
                    @endif
                    <th class="px-4 py-3" scope="col">{{ __('Level at death') }}</th>
                    <th class="px-4 py-3" scope="col">{{ __('Killer') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-800 text-stone-200">
                @foreach ($history as $death)
                    <tr>
                        <td class="px-4 py-3">
                            <time datetime="{{ $death->diedAt->toAtomString() }}">
                                {{ $death->diedAt->format('Y-m-d H:i:s') }}
                            </time>
                        </td>
                        @if ($showVictim)
                            <td class="px-4 py-3">
                                <a class="hover:text-amber-300" href="{{ public_route('characters.show', [
                                    'characterName' => $death->victimName,
                                ]) }}">{{ $death->victimName }}</a>
                            </td>
                        @endif
                        <td class="px-4 py-3">{{ $death->level }}</td>
                        <td class="px-4 py-3">
                            @if ($death->killerIsPlayer && $death->killerName !== null)
                                <a class="hover:text-amber-300" href="{{ public_route('characters.show', [
                                    'characterName' => $death->killerName,
                                ]) }}">{{ $death->killerName }}</a>
                            @elseif ($death->killerIsPlayer)
                                {{ __('Player') }}
                            @else
                                {{ $death->killerName ?? __('Unknown cause') }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
