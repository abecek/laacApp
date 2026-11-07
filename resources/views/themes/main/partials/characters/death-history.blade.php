@if ($history === null)
    <p class="rounded border border-stone-700 p-5 text-stone-300">
        {{ __('Death history is not available yet.') }}
    </p>
@elseif (count($history) === 0)
    <p class="rounded border border-stone-700 p-5 text-stone-300">{{ __('No recent deaths.') }}</p>
@elseif (!$showVictim)
    <ol class="divide-y divide-stone-800 rounded-lg border border-stone-700/80 bg-stone-950/45">
        @foreach ($history as $death)
            <li class="grid min-w-0 grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,2fr)]
                items-start gap-2 px-3 py-3 @sm:gap-3 @sm:px-4 @lg:items-center">
                <time class="text-xs wrap-anywhere text-stone-400 tabular-nums"
                    datetime="{{ $death->diedAt->toAtomString() }}">
                    {{ $death->diedAt->format('Y-m-d H:i') }} UTC
                </time>
                <span class="text-center text-xs wrap-anywhere text-stone-400 tabular-nums">
                    {{ __('Level :level', ['level' => $death->level]) }}
                </span>
                @include('themes.main.partials.characters.death-cause', ['death' => $death, 'alignEnd' => true])
            </li>
        @endforeach
    </ol>
@else
    <div class="overflow-x-auto rounded border border-stone-700 bg-stone-900/80">
        <table class="min-w-full divide-y divide-stone-700 text-left text-sm">
            <thead class="text-xs uppercase text-stone-400">
                <tr>
                    <th class="px-4 py-3" scope="col">{{ __('Time (UTC)') }}</th>
                    <th class="px-4 py-3" scope="col">{{ __('Character') }}</th>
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
                        <td class="px-4 py-3">
                            <a
                                class="underline decoration-stone-500 underline-offset-2 hover:text-amber-300"
                                href="{{ public_route('characters.show', ['characterName' => $death->victimName]) }}"
                            >{{ $death->victimName }}</a>
                        </td>
                        <td class="px-4 py-3">{{ $death->level }}</td>
                        <td class="px-4 py-3">
                            @include('themes.main.partials.characters.death-cause', ['death' => $death])
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
