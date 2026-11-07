@php
    /** @var \App\Application\GameCharacter\Data\PublicOnlineSnapshotData $snapshot */
    $characters = $snapshot->characters;
@endphp

<div id="characters-online" class="mt-6 space-y-6 scroll-mt-24">
    @if ($snapshot->observedAt === null)
        <p class="rounded border border-stone-700 p-5 text-stone-300">
            {{ __('Online information is not available yet.') }}
        </p>
    @elseif ($snapshot->stale)
        <p role="status" class="rounded border border-amber-700 p-5 text-amber-200">
            {{ __('Online information may be outdated. Last checked: :date.', [
                'date' => $snapshot->observedAt->format('Y-m-d H:i:s').' UTC',
            ]) }}
        </p>
    @endif
    @if ($onlineChart !== null)
        @include('themes.main.partials.characters.online-chart', ['points' => $onlineChart])
    @endif
    @if ($snapshot->observedAt !== null)
        <div class="flex flex-wrap items-center justify-between gap-4 text-stone-200">
            <p>{{ __('Players online: :count', ['count' => $characters->total()]) }}</p>
            <label>
                {{ __('Results per page') }}
                <select
                    wire:model.live.number="perPage"
                    class="ml-2 rounded border border-stone-600 bg-stone-950 px-3 py-2"
                >
                    @foreach ($pageSizeOptions as $pageSize)
                        <option value="{{ $pageSize }}">{{ $pageSize }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="overflow-x-auto rounded border border-stone-700 bg-stone-900/80">
            <table class="min-w-full divide-y divide-stone-700 text-left text-sm">
                <thead class="text-xs uppercase text-stone-400">
                    <tr>
                        <th class="px-4 py-3" scope="col">{{ __('Character') }}</th>
                        <th class="px-4 py-3" scope="col">{{ __('Vocation') }}</th>
                        <th class="px-4 py-3 text-right" scope="col">{{ __('Level') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-800 text-stone-200">
                    @forelse ($characters as $character)
                        <tr wire:key="online-{{ $character->name }}">
                            <td class="px-4 py-3">
                                <a
                                    class="underline decoration-stone-500 underline-offset-2 hover:text-amber-300"
                                    href="{{ public_route('characters.show', ['characterName' => $character->name]) }}"
                                >{{ $character->name }}</a>
                            </td>
                            <td class="px-4 py-3">{{ $character->vocationName ?? __('Unknown') }}</td>
                            <td class="px-4 py-3 text-right">{{ $character->level }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-8 text-center text-stone-400">
                            {{ __('No publicly available players in this list.') }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($characters->hasPages())
            {{ $characters->links('themes.main.pagination.livewire', ['scrollTo' => '#characters-online']) }}
        @endif
    @endif
    @include('themes.main.partials.content.list-loading')
</div>
