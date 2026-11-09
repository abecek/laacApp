<section class="min-w-0 space-y-4 rounded-lg border border-stone-700 bg-stone-950/30 p-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-stone-100">{{ __('Guilds') }}</h2>
    </div>
    <x-guild.feedback />
    <ul class="grid gap-4 sm:grid-cols-2">
        @forelse ($guilds as $guild)
            <li class="min-w-0 rounded-lg border border-stone-700 bg-stone-950/50 p-4">
                <a class="flex min-w-0 flex-col items-start gap-4 font-semibold text-amber-200 hover:text-amber-100"
                    href="{{ public_route('guilds.show', ['guildId' => $guild->id]) }}">
                    <x-guild.avatar :$guild />
                    <span class="wrap-anywhere">{{ $guild->name }}</span>
                </a>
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
            {{ __('Joining a guild requires engine integration and is not enabled.') }}
        </p>
        <ul class="divide-y divide-stone-700 text-sm">
            @foreach ($requests as $request)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0 space-y-1">
                        <x-guild.invitation-target :guild="$requestGuilds->get($request->guild_id)"
                            :character="$characters[$request->character_id] ?? null" />
                        <p class="text-xs text-stone-400">{{ __($request->kind) }} · {{ __($request->state) }}</p>
                        <x-guild.recruitment-attribution :$request />
                        @if ($request->message)
                            <p class="whitespace-pre-line wrap-anywhere text-stone-200">{{ $request->message }}</p>
                        @endif
                    </div>
                    @if ($request->state === 'pending')
                        <x-forms.primary-button type="button" wire:click="cancel({{ $request->id }})"
                            wire:loading.attr="disabled">{{ __('Cancel') }}</x-forms.primary-button>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $requests->onEachSide(1)->links() }}
    @endif
</section>
