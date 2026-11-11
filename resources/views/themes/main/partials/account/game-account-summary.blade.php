@use('App\Domain\GameAccount\GameAccountLinkStatus')

@php
    /** @var \App\Application\GameAccount\Data\GameAccountDashboardData $gameAccount */
    $statusLabel = match ($gameAccount->status) {
        GameAccountLinkStatus::Active => __('Game account linked'),
        GameAccountLinkStatus::Pending => __('Game account link pending'),
        GameAccountLinkStatus::PendingEmailVerification => __('Verify your email to activate your game account.'),
        GameAccountLinkStatus::ReconciliationRequired => __('Your game account link needs attention.'),
        GameAccountLinkStatus::Disabled => __('Your game account link is inactive.'),
        null => __('You do not have a linked game account.'),
    };
@endphp

<section aria-labelledby="game-account-title" class="min-w-0 space-y-4 rounded border border-stone-700
    bg-stone-900/80 p-4">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2">
        <h2 id="game-account-title" class="text-sm font-semibold tracking-wide text-amber-300 uppercase">
            {{ __('Game account') }}
        </h2>
        <p @class([
            'rounded border px-2.5 py-1 text-sm wrap-anywhere',
            'border-emerald-600/50 bg-emerald-950 text-emerald-200' =>
                $gameAccount->status === GameAccountLinkStatus::Active,
            'border-stone-700 bg-stone-950/50 text-stone-300' => $gameAccount->status !== GameAccountLinkStatus::Active,
        ])>{{ $statusLabel }}</p>
    </div>

    @if ($gameAccount->status === GameAccountLinkStatus::ReconciliationRequired)
        <a class="inline-flex min-h-11 items-center text-sm text-amber-200 underline underline-offset-2
            hover:text-amber-100" href="{{ public_route('account.support.index') }}">
            {{ __('Support Tickets') }}
        </a>
    @endif

    @if ($gameAccount->status === GameAccountLinkStatus::Active)
        <section aria-labelledby="owned-characters-title" class="@container min-w-0 space-y-3
            border-t border-stone-700 pt-4">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h3 id="owned-characters-title" class="font-semibold text-stone-100">{{ __('My characters') }}</h3>
                <p class="text-sm text-stone-300">
                    {{ __(':count of :maximum characters', [
                        'count' => $gameAccount->characterCount, 'maximum' => $gameAccount->maximumCharacters,
                    ]) }}
                </p>
                @if ($gameAccount->lastCharacterSyncAt !== null)
                    <p class="text-xs text-stone-400">
                        {{ __('Last character sync') }}:
                        <time datetime="{{ $gameAccount->lastCharacterSyncAt->toAtomString() }}">
                            {{ $gameAccount->lastCharacterSyncAt->format('Y-m-d H:i') }} UTC
                        </time>
                    </p>
                @endif
            </div>
            @if ($gameAccount->characters === [])
                <p class="rounded border border-stone-700 bg-stone-950/50 p-3 text-sm text-stone-300">
                    {{ $gameAccount->lastCharacterSyncAt === null
                        ? __('Your character data is not available yet.')
                        : __('No characters to display from the last sync.') }}
                </p>
            @else
                <div class="rounded border border-stone-700 bg-stone-950/50">
                    <table aria-labelledby="owned-characters-title" class="w-full table-fixed text-left text-sm">
                        <colgroup>
                            <col class="w-[35%] @md:w-[28%]">
                            <col>
                            <col class="hidden @md:table-column @md:w-[24%]">
                            <col class="w-12 @md:w-16">
                            <col class="w-12 @md:w-14">
                        </colgroup>
                        <thead class="border-b border-stone-700 text-xs text-stone-400">
                            <tr>
                                <th scope="col" class="px-2 py-2 wrap-anywhere @md:px-3">{{ __('Character') }}</th>
                                <th scope="col" class="px-2 py-2 wrap-anywhere @md:px-3">{{ __('Vocation') }}</th>
                                <th scope="col" class="hidden px-2 py-2 wrap-anywhere @md:table-cell @md:px-3">
                                    {{ __('Guild') }}
                                </th>
                                <th scope="col" class="px-2 py-2 text-right wrap-anywhere @md:px-3">
                                    {{ __('Level') }}
                                </th>
                                <th scope="col" class="py-2 text-center">
                                    <span class="sr-only">{{ __('Actions') }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-700">
                            @foreach ($gameAccount->characters as $character)
                                <tr class="align-top">
                                    <th scope="row"
                                        class="px-2 py-3 font-semibold wrap-anywhere text-stone-100 @md:px-3">
                                        @if ($character->hasPublicProfile)
                                            <a class="hover:text-amber-300"
                                                href="{{ public_route('characters.show', [
                                                    'characterName' => $character->name,
                                                ]) }}"
                                            >{{ $character->name }}</a>
                                        @else
                                            {{ $character->name }}
                                        @endif
                                        @if ($character->guildUrl)
                                            <div class="mt-2 @md:hidden">
                                                <span class="block text-xs font-normal text-stone-400">
                                                    {{ __('Guild') }}
                                                </span>
                                                <a class="inline-flex min-h-11 items-center hover:text-amber-300"
                                                    href="{{ $character->guildUrl }}">{{ $character->guildName }}</a>
                                            </div>
                                        @endif
                                        @if ($character->deletionPending)
                                            <p class="mt-2 text-xs font-normal leading-5 text-red-200">
                                                {{ match ($character->deletionState) {
                                                    'marking' => __('Deletion requested'),
                                                    'cancelling' => __('Restoration in progress'),
                                                    default => __('Pending deletion'),
                                                } }}
                                                @if ($character->deletionDueAt)
                                                    <time datetime="{{ $character->deletionDueAt->toAtomString() }}">
                                                        {{ $character->deletionDueAt->format('Y-m-d H:i') }} UTC
                                                    </time>
                                                @endif
                                            </p>
                                            <a href="{{ public_route('account.support.create', [
                                                'template' => 'character-deletion',
                                                'context' => $character->localId,
                                            ]) }}"
                                                class="text-xs font-normal text-amber-200 underline">
                                                {{ __('Contact support') }}
                                            </a>
                                        @endif
                                    </th>
                                    <td class="px-2 py-3 wrap-anywhere text-stone-300 @md:px-3">
                                        {{ $character->vocationName ?? __('Unknown') }}
                                    </td>
                                    <td class="hidden px-2 py-3 font-semibold wrap-anywhere text-stone-100
                                        @md:table-cell @md:px-3">
                                        @if ($character->guildUrl)
                                            <a class="hover:text-amber-300" href="{{ $character->guildUrl }}">
                                                {{ $character->guildName }}
                                            </a>
                                        @else
                                            <span class="font-normal text-stone-500">—</span>
                                        @endif
                                    </td>
                                    <td class="px-2 py-3 text-right font-medium wrap-anywhere text-amber-200
                                        tabular-nums @md:px-3">{{ $character->level }}</td>
                                    <td class="py-1 text-right">
                                        <details name="owned-character-actions" class="relative" x-data
                                            x-on:click.outside="$el.open = false"
                                            x-on:keydown.escape.stop="$el.open = false;
                                                $el.querySelector('summary').focus()">
                                            <summary class="mx-auto grid size-11 cursor-pointer list-none
                                                place-items-center rounded text-stone-400 transition
                                                hover:bg-stone-800 hover:text-amber-200
                                                focus-visible:outline-2 focus-visible:outline-amber-400
                                                [&::-webkit-details-marker]:hidden"
                                                aria-label="{{ __('Actions for :character', [
                                                    'character' => $character->name,
                                                ]) }}">
                                                <svg class="size-5" aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                                                    <path d="M5 6h14M5 12h14M5 18h14" />
                                                </svg>
                                            </summary>
                                            <div class="absolute right-0 z-20 mt-1 w-44 rounded-lg border
                                                border-stone-600 bg-stone-950 p-2 text-left shadow-lg shadow-black/40">
                                                @if ($character->hasPublicProfile)
                                                    <a href="{{ public_route('characters.show', [
                                                        'characterName' => $character->name,
                                                    ]) }}" class="flex min-h-11 items-center rounded px-3 py-2
                                                        text-sm text-stone-200 hover:bg-stone-800 hover:text-amber-200">
                                                        {{ __('View') }}
                                                    </a>
                                                @else
                                                    <button type="button" disabled aria-disabled="true"
                                                        title="{{ __('Public profile unavailable') }}"
                                                        class="flex min-h-11 w-full cursor-not-allowed items-center
                                                            rounded px-3 py-2 text-sm text-stone-500">
                                                        {{ __('View') }}
                                                    </button>
                                                @endif
                                                @foreach ([
                                                    'avatar' => 'Set Avatar', 'background' => 'Set Background',
                                                ] as $kind => $label)
                                                    @if (config('character-images.enabled')
                                                        && ! $character->deletionPending)
                                                        <button type="button"
                                                            x-on:click="$dispatch('edit-character-image', {
                                                                characterId: {{ $character->localId }},
                                                                kind: '{{ $kind }}'
                                                            }); $el.closest('details').open = false"
                                                            class="flex min-h-11 w-full items-center rounded px-3 py-2
                                                                text-sm text-stone-200 hover:bg-stone-800">
                                                            {{ __($label) }}
                                                        </button>
                                                    @else
                                                        <button type="button" disabled aria-disabled="true"
                                                            title="{{ $character->deletionPending
                                                                ? __('Deletion in progress')
                                                                : __('Not available yet') }}"
                                                            class="flex min-h-11 w-full cursor-not-allowed items-center
                                                                rounded px-3 py-2 text-sm text-stone-500">
                                                            {{ __($label) }}
                                                        </button>
                                                    @endif
                                                @endforeach
                                                @if ($character->guildId !== null && config('game-guilds.enabled')
                                                    && config('game-guilds.management_enabled')
                                                    && config('game-bridge.enabled'))
                                                    <button type="button" @disabled(! $character->canLeaveGuild)
                                                        title="{{ $character->isGuildLeader
                                                            ? __('The guild leader must transfer leadership before leaving.')
                                                            : ($character->deletionPending
                                                                ? __('Deletion in progress')
                                                                : __('Leave guild')) }}"
                                                        x-on:click="$dispatch('open-guild-member-change', {
                                                            guildId: {{ $character->guildId }},
                                                            targetId: {{ $character->localId }}, action: 'leave'
                                                        }); $el.closest('details').open = false"
                                                        class="flex min-h-11 w-full items-center rounded px-3 py-2
                                                            text-sm text-stone-200 hover:bg-stone-800
                                                            disabled:cursor-not-allowed disabled:text-stone-500">
                                                        {{ __('Leave guild') }}
                                                    </button>
                                                @endif
                                                @if (($canDeleteCharacters ?? false) && ! $character->deletionPending)
                                                    <a href="{{ public_route('account.characters.delete', [
                                                        'characterId' => $character->localId,
                                                    ]) }}" class="flex min-h-11 items-center rounded px-3 py-2
                                                        text-sm text-red-200 hover:bg-red-950/50">
                                                        {{ __('Delete') }}
                                                    </a>
                                                @else
                                                <button type="button" disabled class="flex min-h-11 w-full items-center
                                                    rounded px-3 py-2 text-sm text-red-300/60
                                                    disabled:cursor-not-allowed"
                                                    aria-describedby="character-delete-help-{{ $loop->index }}">
                                                    {{ __('Delete') }}
                                                </button>
                                                <p id="character-delete-help-{{ $loop->index }}"
                                                    class="px-3 pb-2 text-xs leading-5 text-stone-400">
                                                    {{ $character->deletionPending
                                                        ? __('Deletion in progress')
                                                        : __('Not available yet') }}
                                                </p>
                                                @endif
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($canCreateCharacter ?? false)
                <div class="flex justify-end">
                    @if ($gameAccount->characterCount >= $gameAccount->maximumCharacters)
                        <div x-data="{ showLimit: false }" class="relative max-w-full rounded"
                            tabindex="0" role="group" aria-label="{{ __('Create character') }}"
                            aria-describedby="character-creation-limit-tooltip"
                            x-on:mouseenter="showLimit = true" x-on:mouseleave="showLimit = false"
                            x-on:focusin="showLimit = true" x-on:focusout="showLimit = false"
                            x-on:keydown.escape="showLimit = false">
                            <button type="button" disabled aria-disabled="true"
                                class="inline-flex min-h-11 cursor-not-allowed items-center justify-center rounded
                                    border border-stone-700 bg-stone-950/30 px-4 py-2 text-sm font-semibold
                                    text-stone-500">
                                {{ __('Create character') }}
                            </button>
                            <span id="character-creation-limit-tooltip" role="tooltip" x-cloak x-show="showLimit"
                                class="absolute right-0 bottom-full z-20 mb-2 w-64 max-w-[calc(100vw-3rem)]
                                    rounded-lg border border-amber-700/60 bg-stone-950 px-3 py-2 text-sm
                                    leading-6 text-amber-100 shadow-lg shadow-black/40">
                                {{ __('Character limit reached (:maximum per account).', [
                                    'maximum' => $gameAccount->maximumCharacters,
                                ]) }}
                            </span>
                        </div>
                    @else
                        <x-forms.primary-link :href="public_route('account.characters.create')">
                            {{ __('Create character') }}
                        </x-forms.primary-link>
                    @endif
                </div>
            @endif
        </section>
    @endif
</section>
