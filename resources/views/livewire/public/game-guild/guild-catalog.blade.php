<div class="min-w-0 space-y-5">
    <form wire:submit="search" novalidate class="flex flex-wrap items-end gap-3">
        <label class="min-w-0 flex-1 space-y-2 text-sm text-laac-body">
            <span>{{ __('Guild name') }}</span>
            <input wire:model="query" maxlength="64" class="laac-field w-full">
        </label>
        <label class="space-y-2 text-sm text-laac-body">
            <span>{{ __('Per page') }}</span>
            <select wire:model="perPage" class="laac-field block p-2">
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
                    class="block h-full rounded-lg border border-laac-border bg-laac-canvas/40 p-4
                        transition hover:border-laac-accent-border/50 focus-visible:outline-2 focus-visible:outline-laac-accent">
                <h2 class="mb-3 font-semibold wrap-anywhere text-laac-accent-text">{{ $guild->name }}</h2>
                <div class="flex min-w-0 flex-wrap items-start gap-4">
                    <x-guild.avatar :$guild />
                    <dl class="min-w-0 flex-1 basis-32 space-y-2 text-sm text-laac-body">
                        <div class="wrap-anywhere"><dt class="inline text-laac-muted">{{ __('Leader') }}:</dt>
                            <dd class="inline">{{ $guild->leader_name ?? __('Unavailable') }}</dd></div>
                        <div><dt class="inline text-laac-muted">{{ __('Average level') }}:</dt>
                            <dd class="inline">{{ $guild->average_level === null
                                ? '—' : number_format((float) $guild->average_level, 0) }}</dd></div>
                        <div><dt class="inline text-laac-muted">{{ __('Members') }}:</dt>
                            <dd class="inline">{{ $guild->members_total }}</dd></div>
                    </dl>
                </div>
                <p class="mt-2 line-clamp-3 text-sm wrap-anywhere text-laac-body">{{ $guild->short_description }}</p>
                </a>
            </li>
        @empty
            <li class="text-laac-muted">{{ __('No guilds found.') }}</li>
        @endforelse
    </ul>
    {{ $guilds->onEachSide(1)->links() }}
</div>
