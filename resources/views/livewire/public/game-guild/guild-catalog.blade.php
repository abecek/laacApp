<div class="min-w-0 space-y-5">
    <form wire:submit="search" novalidate class="flex flex-wrap items-end gap-3">
        <label class="min-w-0 flex-1 space-y-2 text-sm text-stone-300">
            <span>{{ __('Guild name') }}</span>
            <input wire:model="query" maxlength="64" class="w-full rounded border border-stone-600 bg-stone-950 p-3">
        </label>
        <label class="space-y-2 text-sm text-stone-300">
            <span>{{ __('Per page') }}</span>
            <select wire:model="perPage" class="block min-h-11 rounded border border-stone-600 bg-stone-950 p-2">
                @foreach ([25, 50, 100] as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach
            </select>
        </label>
        <x-forms.primary-button>
            {{ __('Search') }}
        </x-forms.primary-button>
    </form>
    <x-guild.feedback />
    <ul class="grid gap-3 sm:grid-cols-2">
        @forelse ($guilds as $guild)
            <li class="min-w-0" wire:key="guild-{{ $guild->id }}">
                <a href="{{ public_route('guilds.show', ['guildId' => $guild->id]) }}"
                    class="block h-full rounded-lg border border-stone-700 bg-stone-950/40 p-4
                        transition hover:border-amber-500/50 focus-visible:outline-2 focus-visible:outline-amber-300">
                <x-guild.avatar :$guild class="mb-4" />
                <span class="font-semibold wrap-anywhere text-amber-200">{{ $guild->name }}</span>
                <p class="mt-2 text-sm text-stone-300">{{ __('Members') }}: {{ $guild->members_total }}</p>
                @if ($guild->leader_name !== null)
                    <p class="mt-1 text-sm wrap-anywhere text-stone-300">{{ __('Leader') }}: {{ $guild->leader_name }}</p>
                @endif
                <p class="mt-2 line-clamp-3 text-sm wrap-anywhere text-stone-300">{{ $guild->description }}</p>
                </a>
            </li>
        @empty
            <li class="text-stone-400">{{ __('No guilds found.') }}</li>
        @endforelse
    </ul>
    {{ $guilds->onEachSide(1)->links() }}
</div>
