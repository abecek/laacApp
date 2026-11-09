@props([
    'character', 'vocationLabel', 'sexLabel', 'lastLoginLabel', 'experienceLabel', 'profileSections',
    'publicRoleLabel' => null, 'gameAccountBanned' => false,
])

<header class="rounded-lg border border-amber-500/25 bg-linear-to-br from-stone-800 via-stone-900 to-stone-950">
    <div @class([
        'grid min-w-0 grid-cols-1 items-start gap-3 p-4 @sm:gap-5 @sm:p-6',
        '@md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]' => $profileSections['outfit'],
    ])>
        <div class="relative isolate grid min-h-[150px] min-w-0 grid-cols-[auto_minmax(0,1fr)]
            items-start gap-3 rounded-lg @sm:gap-5">
            @if ($character->backgroundUrl)
                <img src="{{ $character->backgroundUrl }}" alt="" aria-hidden="true"
                    data-character-profile-background
                    class="pointer-events-none absolute inset-0 z-0 h-full w-full rounded-lg object-cover
                        opacity-80 [mask-image:radial-gradient(ellipse_at_center,#000_50%,transparent_100%)]">
            @endif
            <div class="relative z-10 grid size-12 shrink-0 place-items-center overflow-hidden rounded-lg
                border border-amber-500/25 bg-stone-950/60 text-amber-300 @sm:size-16">
                @if ($character->avatarUrl)
                    <img src="{{ $character->avatarUrl }}" alt="{{ __('Character avatar') }}"
                        class="size-full object-cover" width="64" height="64">
                @else
                    <svg class="size-7 @sm:size-9" aria-hidden="true" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3 19 6v5c0 4.2-2.8 7.6-7 10-4.2-2.4-7-5.8-7-10V6l7-3Z" />
                        <path d="M12 7v8m-4-4h8" />
                    </svg>
                @endif
            </div>
            <div class="relative z-10 min-w-0 drop-shadow-sm">
                <p class="text-xs font-semibold tracking-widest text-amber-300 uppercase">
                    {{ __('Character profile') }}
                </p>
                <h1 class="mt-1 text-2xl leading-tight font-bold wrap-anywhere text-stone-50 @sm:text-4xl">
                    {{ $character->name }}
                </h1>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <span class="rounded bg-amber-400/10 px-2 py-1 text-sm font-semibold text-amber-200">
                        {{ __('Level :level', ['level' => $character->level]) }}
                    </span>
                    <span class="min-w-0 text-sm wrap-anywhere text-stone-200">{{ $vocationLabel }}</span>
                    @if ($publicRoleLabel !== null)
                        <span class="rounded-full border border-sky-500/40 bg-sky-950 px-2 py-0.5
                            text-xs font-semibold wrap-anywhere text-sky-200">
                            {{ $publicRoleLabel }}
                        </span>
                    @endif
                    @if ($character->online !== null)
                        <span @class([
                            'inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-semibold',
                            'border-emerald-500/40 bg-emerald-950 text-emerald-200' => $character->online,
                            'border-stone-600 bg-stone-950 text-stone-300' => !$character->online,
                        ])>
                            <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                            {{ $character->online ? __('Online') : __('Offline') }}
                        </span>
                    @endif
                </div>
            </div>
        </div>
        @if ($profileSections['outfit'])
            <section aria-labelledby="character-outfit" class="min-h-[128px] min-w-0 space-y-2 rounded-lg
                border border-stone-700/80 bg-stone-950/45 p-3 self-stretch @md:col-span-1">
                <h2 id="character-outfit" class="text-sm font-semibold text-stone-100">{{ __('Outfit') }}</h2>
                @if (isset($outfit) && $outfit->hasActualContent())
                    {{ $outfit }}
                @else
                    <p class="text-sm text-stone-400">{{ __('Outfit information is not available yet.') }}</p>
                @endif
            </section>
        @endif
    </div>

    @if ($gameAccountBanned)
        <div class="mx-4 mb-4 flex items-start gap-2 rounded-lg border border-red-500/40 bg-red-950/80
            px-3 py-2 text-sm font-semibold text-red-200 @sm:mx-6">
            <svg class="mt-0.5 size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9" />
                <path d="m6 6 12 12" />
            </svg>
            <span>{{ __('Game account banned') }}</span>
        </div>
    @endif

    <dl class="grid gap-3 border-t border-stone-700/70 px-4 py-4 @xs:grid-cols-2 @lg:grid-cols-3 @sm:px-6">
        <div class="min-w-0">
            <dt class="text-xs font-medium text-stone-400">{{ __('Experience') }}</dt>
            <dd class="mt-1 text-sm font-semibold wrap-anywhere text-stone-100 tabular-nums">{{ $experienceLabel }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-xs font-medium text-stone-400">{{ __('Last login') }}</dt>
            <dd class="mt-1 text-sm font-semibold wrap-anywhere text-stone-100">{{ $lastLoginLabel }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-xs font-medium text-stone-400">{{ __('Sex') }}</dt>
            <dd class="mt-1 text-sm font-semibold wrap-anywhere text-stone-100">{{ $sexLabel }}</dd>
        </div>
        @foreach (['Guild' => $guild ?? null, 'House' => $house ?? null] as $label => $detail)
            <div class="min-w-0">
                <dt class="text-xs font-medium text-stone-400">{{ __($label) }}</dt>
                @if ($label === 'Guild' && $character->guildName && $character->guildUrl)
                    <dd class="mt-1 text-sm font-semibold wrap-anywhere text-stone-100">
                        <a class="text-amber-200 hover:text-amber-100" href="{{ $character->guildUrl }}">
                            {{ $character->guildName }}
                        </a>
                        @if ($character->guildRank)
                            <span class="block text-xs font-medium text-orange-400">{{ $character->guildRank }}</span>
                        @endif
                    </dd>
                @elseif ($detail?->hasActualContent())
                    <dd class="mt-1 text-sm font-semibold wrap-anywhere text-stone-100">{{ $detail }}</dd>
                @else
                    <dd class="mt-1 text-sm text-stone-400">{{ __('No data') }}</dd>
                @endif
            </div>
        @endforeach
    </dl>
</header>

@if ($character->skills !== [])
    <section aria-labelledby="character-skills" class="space-y-3">
        <h2 id="character-skills" class="text-lg font-semibold text-stone-100">{{ __('Skills') }}</h2>
        <dl class="grid grid-cols-2 gap-2 @sm:grid-cols-3 @lg:grid-cols-4">
            @foreach ($character->skills as $skill)
                <div class="min-w-0 rounded-lg border border-stone-700/80 bg-stone-950/45 p-3">
                    <dt class="text-xs font-medium wrap-anywhere text-stone-300">{{ __($skill->label) }}</dt>
                    <dd class="mt-1 text-xl font-semibold wrap-anywhere text-amber-200 tabular-nums">
                        {{ $skill->value }}
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>
@endif

@if ($profileSections['equipment'])
    <section aria-labelledby="character-equipment"
        class="min-w-0 space-y-2 rounded-lg border border-stone-700/80 bg-stone-950/45 p-4">
        <h2 id="character-equipment" class="text-lg font-semibold text-stone-100">{{ __('Equipment') }}</h2>
        @if (isset($equipment) && $equipment->hasActualContent())
            {{ $equipment }}
        @else
            <p class="text-sm text-stone-400">{{ __('Equipment information is not available yet.') }}</p>
        @endif
    </section>
@endif

<section aria-labelledby="character-death-history" class="space-y-3">
    <h2 id="character-death-history" class="text-lg font-semibold text-stone-100">{{ __('Recent deaths') }}</h2>
    @include('themes.main.partials.characters.death-history', [
        'history' => $character->recentDeaths,
        'showVictim' => false,
    ])
</section>
