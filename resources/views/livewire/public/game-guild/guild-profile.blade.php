<div class="min-w-0 space-y-6">
    @if ($guild->leadership_attention && $role !== 'outsider')
        <aside role="status" class="space-y-3 rounded-lg border border-amber-700/50 bg-amber-950/20 p-4 text-amber-200">
            <p>{{ __('This guild needs help restoring active leadership. Please contact the administration.') }}</p>
            <a class="inline-flex min-h-11 items-center font-semibold hover:text-amber-100"
                href="{{ public_route('account.support.create', ['template' => 'guild-leadership', 'context' => $guild->id]) }}">
                {{ __('Contact support') }}
            </a>
        </aside>
    @endif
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
            <div>
                <dt class="text-stone-400">{{ __('Premium required to join') }}</dt>
                <dd class="mt-1 text-stone-200">{{ $guild->premium_required ? __('Yes') : __('No') }}</dd>
            </div>
        </dl>
        <p class="mt-3 whitespace-pre-line text-sm wrap-anywhere text-stone-300">{{ $guild->description }}</p>
        @if ($houses->isNotEmpty())
            <div class="mt-4 border-t border-stone-700 pt-3 text-sm">
                <h3 class="font-semibold text-stone-300">{{ __('Guild houses') }}</h3>
                @foreach ($houses as $house)
                    <a class="mt-2 block text-amber-200 hover:text-amber-100"
                        href="{{ public_route('houses.show', ['houseId' => $house->id]) }}">{{ $house->name }}</a>
                    @if ($guildPremiumCases->get($house->id) !== null)
                        <div class="mt-1 text-amber-200">
                            <x-house.guild-premium-status :case="$guildPremiumCases->get($house->id)" />
                        </div>
                    @endif
                    @if ($showGuildRent)
                        <x-house.guild-rent-status :$house />
                    @endif
                @endforeach
            </div>
        @endif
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
                                @if ($member->banned)
                                    <span class="ml-2 inline-flex rounded border border-red-500/50 bg-red-950/40
                                        px-2 py-0.5 text-xs font-semibold text-red-200">{{ __('Banned') }}</span>
                                @endif
                                <span class="block text-xs wrap-anywhere text-stone-400">{{ $member->title }}</span>
                            </td>
                            <td class="p-3 wrap-anywhere">{{ $member->vocation }}</td>
                            <td class="p-3 tabular-nums">{{ $member->level }}</td>
                            <td class="p-3 text-xs">
                                @if ($member->online === null)
                                    <span class="inline-block" x-data="{
                                        showStatusHelp: false,
                                        getStatusHelpPosition() {
                                            if (!this.showStatusHelp) return {}
                                            const anchor = this.$refs.statusTrigger.getBoundingClientRect()
                                            const spaceBelow = window.innerHeight - anchor.bottom
                                            return {
                                                left: Math.max(8, Math.min(anchor.left, window.innerWidth - 232)) + 'px',
                                                top: spaceBelow >= 120 ? (anchor.bottom + 8) + 'px' : 'auto',
                                                bottom: spaceBelow < 120 ? (window.innerHeight - anchor.top + 8) + 'px' : 'auto',
                                            }
                                        },
                                    }"
                                        x-on:click.outside="showStatusHelp = false"
                                        x-on:scroll.window.capture="showStatusHelp = false"
                                        x-on:resize.window="showStatusHelp = false"
                                        x-on:mouseenter="showStatusHelp = true" x-on:mouseleave="showStatusHelp = false"
                                        x-on:focusin="showStatusHelp = true" x-on:focusout="showStatusHelp = false"
                                        x-on:keydown.escape.stop="showStatusHelp = false">
                                        <button type="button" x-ref="statusTrigger"
                                            class="min-h-11 text-left text-stone-400"
                                            x-on:click="showStatusHelp = !showStatusHelp"
                                            aria-describedby="member-status-{{ $loop->index }}">
                                            {{ __('Status unavailable') }}
                                        </button>
                                        <template x-teleport="body">
                                            <span id="member-status-{{ $loop->index }}" role="tooltip" x-cloak
                                                x-show="showStatusHelp" x-bind:style="getStatusHelpPosition()"
                                                class="fixed z-50 w-56 rounded border border-stone-600
                                                    bg-stone-950 p-3 text-xs text-stone-200 shadow-lg">
                                                {{ __('Online information is missing or outdated. This does not mean the character is offline.') }}
                                            </span>
                                        </template>
                                    </span>
                                @else
                                    <span @class(['font-semibold', 'text-emerald-300' => $member->online,
                                        'text-stone-400' => !$member->online])>
                                        {{ $member->online ? __('Online') : __('Offline') }}
                                    </span>
                                @endif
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
        <section class="min-w-0 space-y-3">
            <h2 class="text-lg font-semibold text-stone-100">{{ __('Guild wars') }}</h2>
            <livewire:public.game-guild.guild-war-list :guild-id="$guild->id" :key="'guild-wars-'.$guild->id" />
        </section>
        <livewire:public.game-guild.guild-war-diplomacy :guild-id="$guild->id" />
    @endif
</div>
