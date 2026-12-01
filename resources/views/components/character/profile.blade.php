@props([
    'character', 'vocationLabel', 'sexLabel', 'lastLoginLabel', 'experienceLabel', 'profileSections',
    'publicRoleLabel' => null, 'gameAccountBanned' => false,
])

<header class="rounded-lg border border-laac-accent-border/25 bg-linear-to-br from-laac-raised via-laac-surface to-laac-canvas">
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
                border border-laac-accent-border/25 bg-laac-canvas/60 text-laac-accent @sm:size-16">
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
                <p class="text-xs font-semibold tracking-widest text-laac-accent uppercase">
                    {{ __('Character profile') }}
                </p>
                <h1 class="mt-1 text-2xl leading-tight font-bold wrap-anywhere text-laac-heading @sm:text-4xl">
                    {{ $character->name }}
                </h1>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <span class="rounded bg-laac-accent-strong/10 px-2 py-1 text-sm font-semibold text-laac-accent-text">
                        {{ __('Level :level', ['level' => $character->level]) }}
                    </span>
                    <span class="min-w-0 text-sm wrap-anywhere text-laac-strong">{{ $vocationLabel }}</span>
                    @if ($publicRoleLabel !== null)
                        <span class="rounded-full border border-laac-character-role-border/40 bg-laac-character-role-surface px-2 py-0.5
                            text-xs font-semibold wrap-anywhere text-laac-character-role-text">
                            {{ $publicRoleLabel }}
                        </span>
                    @endif
                    @if ($character->online !== null)
                        <span @class([
                            'inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-semibold',
                            'border-laac-character-online-border/40 bg-laac-character-online-surface text-laac-character-online-text' => $character->online,
                            'border-laac-border-strong bg-laac-canvas text-laac-body' => !$character->online,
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
                border border-laac-border/80 bg-laac-canvas/45 p-3 self-stretch @md:col-span-1">
                <h2 id="character-outfit" class="text-sm font-semibold text-laac-heading">{{ __('Outfit') }}</h2>
                @if (isset($outfit) && $outfit->hasActualContent())
                    {{ $outfit }}
                @else
                    <p class="text-sm text-laac-muted">{{ __('Outfit information is not available yet.') }}</p>
                @endif
            </section>
        @endif
    </div>

    @if ($gameAccountBanned)
        <div class="mx-4 mb-4 flex items-start gap-2 rounded-lg border border-laac-game-ban-border/40 bg-laac-game-ban-surface/80
            px-3 py-2 text-sm font-semibold text-laac-game-ban-text @sm:mx-6">
            <svg class="mt-0.5 size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9" />
                <path d="m6 6 12 12" />
            </svg>
            <span>{{ __('Game account banned') }}</span>
        </div>
    @endif

    <dl class="grid gap-3 border-t border-laac-border/70 px-4 py-4 @xs:grid-cols-2 @lg:grid-cols-3 @sm:px-6">
        <div class="min-w-0">
            <dt class="text-xs font-medium text-laac-muted">{{ __('Experience') }}</dt>
            <dd class="mt-1 text-sm font-semibold wrap-anywhere text-laac-text tabular-nums">{{ $experienceLabel }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-xs font-medium text-laac-muted">{{ __('Last login') }}</dt>
            <dd class="mt-1 text-sm font-semibold wrap-anywhere text-laac-text">{{ $lastLoginLabel }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-xs font-medium text-laac-muted">{{ __('Sex') }}</dt>
            <dd class="mt-1 text-sm font-semibold wrap-anywhere text-laac-text">{{ $sexLabel }}</dd>
        </div>
        @foreach (['Guild' => $guild ?? null, 'House' => $house ?? null] as $label => $detail)
            <div class="min-w-0">
                <dt class="text-xs font-medium text-laac-muted">{{ __($label) }}</dt>
                @if ($label === 'Guild' && $character->guildName && $character->guildUrl)
                    <dd class="mt-1 text-sm font-semibold wrap-anywhere text-laac-text">
                        <a class="text-laac-accent-text hover:text-laac-accent-heading" href="{{ $character->guildUrl }}">
                            {{ $character->guildName }}
                        </a>
                        @if ($character->guildRank)
                            <span class="block text-xs font-medium text-laac-guild-rank">{{ $character->guildRank }}</span>
                        @endif
                    </dd>
                @elseif ($detail?->hasActualContent())
                    <dd class="mt-1 text-sm font-semibold wrap-anywhere text-laac-text">{{ $detail }}</dd>
                @else
                    <dd class="mt-1 text-sm text-laac-muted">{{ __('No data') }}</dd>
                @endif
            </div>
        @endforeach
    </dl>
</header>

@if ($character->skills !== [])
    <section aria-labelledby="character-skills" class="space-y-3">
        <h2 id="character-skills" class="text-lg font-semibold text-laac-heading">{{ __('Skills') }}</h2>
        <dl class="grid grid-cols-2 gap-2 @sm:grid-cols-3 @lg:grid-cols-4">
            @foreach ($character->skills as $skill)
                <div class="laac-panel laac-panel--inset min-w-0 p-3">
                    <dt class="text-xs font-medium wrap-anywhere text-laac-body">{{ __($skill->label) }}</dt>
                    <dd class="mt-1 text-xl font-semibold wrap-anywhere text-laac-accent-text tabular-nums">
                        {{ $skill->value }}
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>
@endif

@if ($profileSections['equipment'])
    <section aria-labelledby="character-equipment"
        class="laac-panel laac-panel--inset min-w-0 space-y-2">
        <h2 id="character-equipment" class="text-lg font-semibold text-laac-heading">{{ __('Equipment') }}</h2>
        @if (isset($equipment) && $equipment->hasActualContent())
            {{ $equipment }}
        @else
            <p class="text-sm text-laac-muted">{{ __('Equipment information is not available yet.') }}</p>
        @endif
    </section>
@endif

<section aria-labelledby="character-death-history" class="space-y-3">
    <h2 id="character-death-history" class="text-lg font-semibold text-laac-heading">{{ __('Recent deaths') }}</h2>
    @include(public_theme_view('partials.characters.death-history'), [
        'history' => $character->recentDeaths,
        'showVictim' => false,
    ])
</section>
