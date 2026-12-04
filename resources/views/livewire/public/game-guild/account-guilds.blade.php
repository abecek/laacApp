@inject('recruitmentLabels', 'App\Application\GameGuild\ViewModels\GuildRecruitmentLabels')

<section id="account-guilds" wire:poll.10s.visible class="laac-panel laac-panel--inset min-w-0 space-y-4">
    <h2 class="laac-section-label">{{ __('Guilds') }}</h2>
    <ul class="grid gap-4 sm:grid-cols-2">
        @forelse ($guilds as $guild)
            <li class="min-w-0 rounded-lg border border-laac-border bg-laac-canvas/50 p-4">
                <a class="mb-3 block font-semibold wrap-anywhere text-laac-accent-text hover:text-laac-accent-heading"
                    href="{{ public_route('guilds.show', ['guildId' => $guild->id]) }}">
                    {{ $guild->name }}
                </a>
                <div class="flex min-w-0 items-start gap-3">
                    <x-guild.avatar :$guild />
                    <ul class="theme-scrollbar max-h-32 min-w-0 flex-1 space-y-2 overflow-y-auto overscroll-contain pr-2 text-sm"
                        tabindex="0" aria-label="{{ __('My characters') }}">
                        @foreach ($guildCharacters[$guild->external_id] ?? [] as $character)
                            <li class="flex min-w-0 items-center gap-2">
                                <span class="min-w-0 flex-1">
                                @if ($character['url'] !== null)
                                    <a class="block truncate font-semibold text-laac-accent-text hover:text-laac-accent-heading"
                                        href="{{ $character['url'] }}" title="{{ $character['name'] }}">
                                        {{ $character['name'] }}
                                    </a>
                                @else
                                    <span class="block truncate text-laac-strong" title="{{ $character['name'] }}">
                                        {{ $character['name'] }}
                                    </span>
                                @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </li>
        @empty
            <li class="text-laac-muted">{{ __('Your characters do not belong to a guild.') }}</li>
        @endforelse
    </ul>
    {{ $guilds->onEachSide(1)->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#account-guilds']) }}
    @if (config('game-guilds.creation_enabled'))
        <div class="flex justify-end">
            @if ($creationUnavailableReason !== null)
                <div x-data="{ showReason: false }" class="relative max-w-full rounded" tabindex="0" role="group"
                    aria-label="{{ __('Create guild') }}" aria-describedby="guild-creation-unavailable"
                    x-on:mouseenter="showReason = true" x-on:mouseleave="showReason = false"
                    x-on:focusin="showReason = true" x-on:focusout="showReason = false"
                    x-on:click="showReason = !showReason" x-on:keydown.escape="showReason = false">
                    <button type="button" disabled aria-disabled="true"
                        class="inline-flex min-h-11 cursor-not-allowed items-center justify-center rounded
                            border border-laac-border bg-laac-canvas/30 px-4 py-2 text-sm font-semibold text-laac-dim">
                        {{ __('Create guild') }}
                    </button>
                    <span id="guild-creation-unavailable" role="tooltip" x-cloak x-show="showReason"
                        class="laac-tooltip absolute right-0 bottom-full z-20 mb-2 w-72 max-w-[calc(100vw-3rem)] px-3 py-2 text-sm leading-6 text-laac-accent-heading">
                        {{ $creationUnavailableReason }}
                    </span>
                </div>
            @else
                <x-forms.primary-link :href="public_route('account.guilds.create')">
                    {{ __('Create guild') }}
                </x-forms.primary-link>
            @endif
        </div>
    @endif
    @if ($sourceInvites->isNotEmpty())
        <h3 class="text-sm font-semibold text-laac-strong">{{ __('Invitations from the game') }}</h3>
        <p class="text-sm text-laac-muted">{{ __('These invitations are read-only. Joining requires engine integration.') }}</p>
        <ul class="space-y-2 text-sm text-laac-body">
            @foreach ($sourceInvites as $invite)
                <li><x-guild.invitation-target :guild="$sourceGuilds->get($invite->guild_id)"
                    :character="$characters[$invite->character_id] ?? null" /></li>
            @endforeach
        </ul>
        {{ $sourceInvites->onEachSide(1)->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#account-guilds']) }}
    @endif
    @if ($requests->isNotEmpty())
        <h3 class="text-sm font-semibold text-laac-strong">{{ __('Recruitment requests') }}</h3>
        <p class="text-sm text-laac-accent-text">
            {{ config('game-bridge.enabled')
                ? (config('game-guilds.write_backend') === 'bridge'
                    ? __('Admission completes after game confirmation. Online characters do not need to log out.')
                    : __('The joining character must be logged out. Admission completes after game confirmation.'))
                : __('Game bridge is disabled.') }}
        </p>
        <ul class="divide-y divide-laac-border text-sm">
            @foreach ($requests as $request)
                <li wire:key="account-guild-request-{{ $request->id }}"
                    class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0 space-y-1">
                        <x-guild.invitation-target :guild="$requestGuilds->get($request->guild_id)"
                            :character="$characters[$request->character_id] ?? null" />
                        <p class="text-xs text-laac-muted">{{ __($recruitmentLabels->kind($request->kind)) }} · {{ __($recruitmentLabels->state($request->state)) }}</p>
                        <p class="text-xs text-laac-muted">
                            {{ $request->kind === 'application' ? __('Applied on') : __('Invited on') }}:
                            <time datetime="{{ $request->created_at->toIso8601String() }}">
                                {{ $request->created_at->utc()->format('Y-m-d H:i') }} UTC
                            </time>
                        </p>
                        @if ($request->decided_at !== null)
                            <p class="text-xs text-laac-muted">
                                {{ $request->state === 'superseded' ? __('No longer applicable since') : __('Decision recorded') }}:
                                <time datetime="{{ $request->decided_at->toIso8601String() }}">
                                    {{ $request->decided_at->utc()->format('Y-m-d H:i') }} UTC
                                </time>
                            </p>
                        @elseif ($request->state === 'processing')
                            <p class="text-xs text-laac-muted">
                                {{ __('Joining requested') }}: {{ $request->updated_at->utc()->format('Y-m-d H:i') }} UTC
                            </p>
                        @endif
                        <x-guild.recruitment-attribution :$request />
                        <x-guild.recruitment-closure :$request />
                        @if ($request->state !== 'superseded')
                            <x-guild.admission-result :code="$request->admission_result_code" />
                        @endif
                        @if ($request->message)
                            <p class="whitespace-pre-line wrap-anywhere text-laac-strong">{{ $request->message }}</p>
                        @endif
                    </div>
                    @if ($request->state === 'pending' && in_array($request->guild_id, $liveRequestGuildIds, true))
                        @if ($request->kind === 'invitation' && config('game-bridge.enabled'))
                            <x-forms.primary-button type="button" wire:click="accept({{ $request->id }})"
                                wire:loading.attr="disabled">{{ __('Accept invitation') }}</x-forms.primary-button>
                        @endif
                        <x-forms.primary-button type="button" wire:click="cancel({{ $request->id }})"
                            wire:loading.attr="disabled">{{ __('Cancel') }}</x-forms.primary-button>
                    @endif
                    @if ($feedbackRequestId === $request->id && ($errors->any() || $statusMessage !== null))
                        <div class="w-full min-w-0" data-request-feedback="{{ $request->id }}">
                            <x-guild.feedback :$statusMessage />
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $requests->onEachSide(1)->links(public_theme_view('pagination.livewire'), ['scrollTo' => '#account-guilds']) }}
    @endif
</section>
