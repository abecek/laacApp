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
                <h2 class="mb-3 font-semibold wrap-anywhere text-amber-200">{{ $guild->name }}</h2>
                <div class="flex min-w-0 flex-wrap items-start gap-4">
                    <x-guild.avatar :$guild />
                    <dl class="min-w-0 flex-1 basis-32 space-y-2 text-sm text-stone-300">
                        <div class="wrap-anywhere"><dt class="inline text-stone-400">{{ __('Leader') }}:</dt>
                            <dd class="inline">{{ $guild->leader_name ?? __('Unavailable') }}</dd></div>
                        <div><dt class="inline text-stone-400">{{ __('Average level') }}:</dt>
                            <dd class="inline">{{ $guild->average_level === null
                                ? '—' : number_format((float) $guild->average_level, 0) }}</dd></div>
                        <div><dt class="inline text-stone-400">{{ __('Members') }}:</dt>
                            <dd class="inline">{{ $guild->members_total }}</dd></div>
                    </dl>
                </div>
                <p class="mt-2 line-clamp-3 text-sm wrap-anywhere text-stone-300">{{ $guild->short_description }}</p>
                </a>
            </li>
        @empty
            <li class="text-stone-400">{{ __('No guilds found.') }}</li>
        @endforelse
    </ul>
    {{ $guilds->onEachSide(1)->links() }}
</div>
