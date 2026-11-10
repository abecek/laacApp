<section wire:poll.10s.visible class="min-w-0 space-y-4 rounded-lg border border-stone-700 bg-stone-950/30 p-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-stone-100">{{ __('Guilds') }}</h2>
    </div>
    <x-guild.feedback :$statusMessage />
    <ul class="grid gap-4 sm:grid-cols-2">
        @forelse ($guilds as $guild)
            <li class="min-w-0 rounded-lg border border-stone-700 bg-stone-950/50 p-4">
                <a class="mb-3 block font-semibold wrap-anywhere text-amber-200 hover:text-amber-100"
                    href="{{ public_route('guilds.show', ['guildId' => $guild->id]) }}">
                    {{ $guild->name }}
                </a>
                <div class="flex min-w-0 items-start gap-3">
                    <x-guild.avatar :$guild />
                    <ul class="max-h-32 min-w-0 flex-1 space-y-2 overflow-y-auto overscroll-contain pr-2 text-sm"
                        tabindex="0" aria-label="{{ __('My characters') }}">
                        @foreach ($guildCharacters[$guild->external_id] ?? [] as $character)
                            <li class="min-w-0">
                                @if ($character['url'] !== null)
                                    <a class="block truncate font-semibold text-amber-200 hover:text-amber-100"
                                        href="{{ $character['url'] }}" title="{{ $character['name'] }}">
                                        {{ $character['name'] }}
                                    </a>
                                @else
                                    <span class="block truncate text-stone-200" title="{{ $character['name'] }}">
                                        {{ $character['name'] }}
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </li>
        @empty
            <li class="text-stone-400">{{ __('Your characters do not belong to a guild.') }}</li>
        @endforelse
    </ul>
    @if (config('game-guilds.creation_enabled'))
        <div class="flex justify-end">
            <x-forms.primary-link :href="public_route('account.guilds.create')">
                {{ __('Create guild') }}
            </x-forms.primary-link>
        </div>
    @endif
    @if ($sourceInvites->isNotEmpty())
        <h3 class="text-sm font-semibold text-stone-200">{{ __('Invitations from the game') }}</h3>
        <p class="text-sm text-stone-400">{{ __('These invitations are read-only. Joining requires engine integration.') }}</p>
        <ul class="space-y-2 text-sm text-stone-300">
            @foreach ($sourceInvites as $invite)
                <li><x-guild.invitation-target :guild="$sourceGuilds->get($invite->guild_id)"
                    :character="$characters[$invite->character_id] ?? null" /></li>
            @endforeach
        </ul>
        {{ $sourceInvites->onEachSide(1)->links() }}
    @endif
    @if ($requests->isNotEmpty())
        <h3 class="text-sm font-semibold text-stone-200">{{ __('Recruitment requests') }}</h3>
        <p class="text-sm text-amber-200">
            {{ config('game-bridge.enabled')
                ? __('The joining character must be logged out. Admission completes after game confirmation.')
                : __('Game bridge is disabled.') }}
        </p>
        <ul class="divide-y divide-stone-700 text-sm">
            @foreach ($requests as $request)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0 space-y-1">
                        <x-guild.invitation-target :guild="$requestGuilds->get($request->guild_id)"
                            :character="$characters[$request->character_id] ?? null" />
                        <p class="text-xs text-stone-400">{{ __($request->kind) }} · {{ __($request->state) }}</p>
                        <p class="text-xs text-stone-400">
                            {{ __('Request created') }}:
                            <time datetime="{{ $request->created_at->toIso8601String() }}">
                                {{ $request->created_at->utc()->format('Y-m-d H:i') }} UTC
                            </time>
                        </p>
                        @if ($request->decided_at !== null)
                            <p class="text-xs text-stone-400">
                                {{ __('Decision recorded') }}:
                                <time datetime="{{ $request->decided_at->toIso8601String() }}">
                                    {{ $request->decided_at->utc()->format('Y-m-d H:i') }} UTC
                                </time>
                            </p>
                        @elseif ($request->state === 'processing')
                            <p class="text-xs text-stone-400">
                                {{ __('Joining requested') }}: {{ $request->updated_at->utc()->format('Y-m-d H:i') }} UTC
                            </p>
                        @endif
                        <x-guild.recruitment-attribution :$request />
                        <x-guild.admission-result :code="$request->admission_result_code" />
                        @if ($request->message)
                            <p class="whitespace-pre-line wrap-anywhere text-stone-200">{{ $request->message }}</p>
                        @endif
                    </div>
                    @if ($request->state === 'pending')
                        @if ($request->kind === 'invitation' && config('game-bridge.enabled'))
                            <x-forms.primary-button type="button" wire:click="accept({{ $request->id }})"
                                wire:loading.attr="disabled">{{ __('Accept invitation') }}</x-forms.primary-button>
                        @endif
                        <x-forms.primary-button type="button" wire:click="cancel({{ $request->id }})"
                            wire:loading.attr="disabled">{{ __('Cancel') }}</x-forms.primary-button>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $requests->onEachSide(1)->links() }}
    @endif
</section>
