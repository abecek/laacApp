@if ($history === null)
    <p class="rounded border border-laac-border p-5 text-laac-body">
        {{ __('Death history is not available yet.') }}
    </p>
@elseif (count($history) === 0)
    <p class="rounded border border-laac-border p-5 text-laac-body">{{ __('No recent deaths.') }}</p>
@elseif (!$showVictim)
    <ol class="divide-y divide-laac-border-soft rounded-lg border border-laac-border/80 bg-laac-canvas/45">
        @foreach ($history as $death)
            <li class="grid min-w-0 grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,2fr)]
                items-start gap-2 px-3 py-3 @sm:gap-3 @sm:px-4 @lg:items-center">
                <time class="text-xs wrap-anywhere text-laac-muted tabular-nums"
                    datetime="{{ $death->diedAt->toAtomString() }}">
                    {{ $death->diedAt->format('Y-m-d H:i') }} UTC
                </time>
                <span class="text-center text-xs wrap-anywhere text-laac-muted tabular-nums">
                    {{ __('Level :level', ['level' => $death->level]) }}
                </span>
                @include(public_theme_view('partials.characters.death-cause'), ['death' => $death])
            </li>
        @endforeach
    </ol>
@else
    <div class="laac-table-frame theme-scrollbar">
        <table class="laac-table min-w-full divide-y divide-laac-border text-left text-sm">
            <thead class="text-xs uppercase">
                <tr>
                    <th scope="col">{{ __('Time (UTC)') }}</th>
                    <th scope="col">{{ __('Character') }}</th>
                    <th scope="col">{{ __('Level at death') }}</th>
                    <th scope="col">{{ __('Killer') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-laac-border-soft text-laac-strong">
                @foreach ($history as $death)
                    <tr>
                        <td>
                            <time datetime="{{ $death->diedAt->toAtomString() }}">
                                {{ $death->diedAt->format('Y-m-d H:i:s') }}
                            </time>
                        </td>
                        <td>
                            <a
                                class="underline decoration-laac-dim underline-offset-2 hover:text-laac-accent"
                                href="{{ public_route('characters.show', ['characterName' => $death->victimName]) }}"
                            >{{ $death->victimName }}</a>
                        </td>
                        <td>{{ $death->level }}</td>
                        <td>
                            @include(public_theme_view('partials.characters.death-cause'), ['death' => $death])
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
