<div class="min-w-0 space-y-6">
    <header class="rounded-lg border border-amber-500/25 bg-stone-950/40 p-5">
        <h2 class="mb-4 text-2xl font-bold wrap-anywhere text-amber-100">{{ $guild->name }}</h2>
        <div class="mb-5 flex flex-col items-start gap-4 sm:flex-row sm:flex-wrap sm:justify-between">
            <x-guild.avatar :$guild />
            @if ($role !== 'outsider' && config('game-guilds.management_enabled'))
                <div class="flex flex-wrap justify-end gap-3">
                @if ($role === 'leader')
                <x-forms.primary-link :href="public_route('account.guilds.manage', ['guildId' => $guild->id])">
                    {{ __('Manage guild') }}
                </x-forms.primary-link>
                @endif
                <x-forms.primary-link :href="public_route('account.guilds.members', ['guildId' => $guild->id])">
                    {{ __('Members') }}
                </x-forms.primary-link>
                <x-forms.primary-link :href="public_route('account.guilds.recruitment', ['guildId' => $guild->id])">
                    {{ __('Recruitment') }}
                </x-forms.primary-link>
                </div>
            @endif
        </div>
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-stone-400">{{ __('Leader') }}</dt><dd class="mt-1 text-stone-200">
                @if ($leader && $leader['url'])
                    <a class="text-amber-200 hover:text-amber-100" href="{{ $leader['url'] }}">{{ $leader['name'] }}</a>
                @else
                    {{ $leader['name'] ?? __('Unavailable') }}
                @endif
            </dd></div>
            <div><dt class="text-stone-400">{{ __('Founded') }}</dt><dd class="mt-1 text-stone-200">
                {{ (int) $guild->data['creationdata'] > 0
                    ? gmdate('Y-m-d', (int) $guild->data['creationdata']) : __('Unknown') }}
            </dd></div>
            <div><dt class="text-stone-400">{{ __('Members') }}</dt><dd class="mt-1 text-stone-200">
                {{ $memberCount }}
            </dd></div>
            <div><dt class="text-stone-400">{{ __('Average level') }}</dt><dd class="mt-1 text-stone-200">
                {{ $averageLevel === null ? '—' : number_format((float) $averageLevel, 0) }}
            </dd></div>
            <x-guild.recruitment-mode :mode="$guild->recruitment_mode" :tooltip-id="'guild-recruitment-'.$guild->id" />
        </dl>
        <p class="mt-3 whitespace-pre-line text-sm wrap-anywhere text-stone-300">{{ $guild->description }}</p>
    </header>
    <section class="min-w-0 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-stone-100">{{ __('Guild members') }}</h2>
            <label class="text-sm text-stone-300">{{ __('Per page') }}
                <select wire:model.live="perPage" class="ml-2 min-h-11 rounded border border-stone-600 bg-stone-950 p-2">
                    @foreach ([25, 50, 100] as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach
                </select>
            </label>
        </div>
        <div class="overflow-x-auto rounded-lg border border-stone-700">
            <table class="w-full text-left text-sm">
                <thead class="bg-stone-950 text-stone-400"><tr>
                    @foreach (['Rank', 'Character', 'Vocation', 'Level', 'Status'] as $label)
                        <th class="p-3">{{ __($label) }}</th>
                    @endforeach
                </tr></thead>
                <tbody class="divide-y divide-stone-700 text-stone-200">
                    @forelse ($members as $member)
                        <tr>
                            <td class="p-3 wrap-anywhere">{{ $member->rank }}</td>
                            <td class="p-3">
                                @if ($member->publicUrl)
                                    <a class="text-amber-200 hover:text-amber-100" href="{{ $member->publicUrl }}">
                                        {{ $member->name }}
                                    </a>
                                @else
                                    {{ $member->name }}
                                @endif
                                <span class="block text-xs wrap-anywhere text-stone-400">{{ $member->title }}</span>
                            </td>
                            <td class="p-3 wrap-anywhere">{{ $member->vocation }}</td>
                            <td class="p-3 tabular-nums">{{ $member->level }}</td>
                            <td class="p-3 text-xs">
                                {{ $member->online === null ? '—' : ($member->online ? __('Online') : __('Offline')) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-4 text-stone-400">{{ __('No public members available.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $members->onEachSide(1)->links() }}
    </section>
    @if (config('game-guilds.wars_enabled'))
        <section class="space-y-3">
            <h2 class="text-lg font-semibold text-stone-100">{{ __('Guild wars') }}</h2>
            <ul class="space-y-2 text-sm">
                @forelse ($wars as $war)
                    <li><a class="text-amber-200 hover:text-amber-100"
                        href="{{ public_route('guilds.war', ['warId' => $war->id]) }}">
                        {{ $war->data['name1'] }} — {{ $war->data['name2'] }}</a>
                        <span class="ml-2 text-stone-400">{{ __($war->state) }}</span></li>
                @empty
                    <li class="text-stone-400">{{ __('No recorded wars.') }}</li>
                @endforelse
            </ul>
        </section>
    @endif
</div>
