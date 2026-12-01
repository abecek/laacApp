@php
    /** @var \App\Application\GameCharacter\Data\PublicOnlineSnapshotData $snapshot */
    $characters = $snapshot->characters;
@endphp

<div id="characters-online" class="mt-6 space-y-6 scroll-mt-24">
    @if ($snapshot->observedAt === null)
        <p class="rounded border border-laac-border p-5 text-laac-body">
            {{ __('Online information is not available yet.') }}
        </p>
    @elseif ($snapshot->stale)
        <p role="status" class="laac-feedback laac-state-warning">
            {{ __('Online information may be outdated. Last checked: :date.', [
                'date' => $snapshot->observedAt->format('Y-m-d H:i:s').' UTC',
            ]) }}
        </p>
    @endif
    @if ($onlineChart !== null)
        @include(public_theme_view('partials.characters.online-chart'), ['points' => $onlineChart])
    @endif
    @if ($snapshot->observedAt !== null)
        <div class="flex flex-wrap items-center justify-between gap-4 text-laac-strong">
            <p>{{ __('Players online: :count', ['count' => $characters->total()]) }}</p>
            <label>
                {{ __('Results per page') }}
                <select
                    wire:model.live.number="perPage"
                    class="laac-field ml-2"
                >
                    @foreach ($pageSizeOptions as $pageSize)
                        <option value="{{ $pageSize }}">{{ $pageSize }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="laac-table-frame theme-scrollbar">
            <table class="laac-table min-w-full divide-y divide-laac-border text-left text-sm">
                <thead class="text-xs uppercase">
                    <tr>
                        <th scope="col">{{ __('Character') }}</th>
                        <th scope="col">{{ __('Vocation') }}</th>
                        <th class="text-right" scope="col">{{ __('Level') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-laac-border-soft text-laac-strong">
                    @forelse ($characters as $character)
                        <tr wire:key="online-{{ $character->name }}">
                            <td>
                                <a
                                    class="underline decoration-laac-dim underline-offset-2 hover:text-laac-accent"
                                    href="{{ public_route('characters.show', ['characterName' => $character->name]) }}"
                                >{{ $character->name }}</a>
                            </td>
                            <td>{{ $character->vocationName ?? __('Unknown') }}</td>
                            <td class="text-right">{{ $character->level }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-8 text-center text-laac-muted">
                            {{ __('No publicly available players in this list.') }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($characters->hasPages())
            {{ $characters->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#characters-online']) }}
        @endif
    @endif
    @include(public_theme_view('partials.content.list-loading'))
</div>
