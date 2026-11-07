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
            'border-emerald-600/50 bg-emerald-950 text-emerald-200' => $gameAccount->status === GameAccountLinkStatus::Active,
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
                            <col class="w-[42%]">
                            <col class="w-[39%]">
                            <col class="w-[19%]">
                        </colgroup>
                        <thead class="border-b border-stone-700 text-xs text-stone-400">
                            <tr>
                                <th scope="col" class="px-2 py-2 wrap-anywhere @md:px-3">{{ __('Character') }}</th>
                                <th scope="col" class="px-2 py-2 wrap-anywhere @md:px-3">{{ __('Vocation') }}</th>
                                <th scope="col" class="px-2 py-2 text-right wrap-anywhere @md:px-3">{{ __('Level') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-700">
                            @foreach ($gameAccount->characters as $character)
                                <tr class="align-top">
                                    <th scope="row" class="px-2 py-3 font-semibold wrap-anywhere text-stone-100 @md:px-3">
                                        @if ($character->hasPublicProfile)
                                            <a class="underline decoration-stone-500 underline-offset-2
                                                hover:text-amber-300"
                                                href="{{ public_route('characters.show', [
                                                    'characterName' => $character->name,
                                                ]) }}"
                                            >{{ $character->name }}</a>
                                        @else
                                            {{ $character->name }}
                                        @endif
                                    </th>
                                    <td class="px-2 py-3 wrap-anywhere text-stone-300 @md:px-3">
                                        {{ $character->vocationName ?? __('Unknown') }}
                                    </td>
                                    <td class="px-2 py-3 text-right font-medium wrap-anywhere text-amber-200
                                        tabular-nums @md:px-3">{{ $character->level }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</section>
