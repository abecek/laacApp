@props(['character', 'vocationLabel', 'sexLabel', 'lastLoginLabel', 'experienceLabel', 'profileSections'])

<header class="rounded-lg border border-amber-500/25 bg-linear-to-br from-stone-800 via-stone-900 to-stone-950">
    <div class="flex min-w-0 items-start gap-3 p-4 @sm:gap-5 @sm:p-6">
        <div class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-lg border border-amber-500/25
            bg-stone-950/60 text-amber-300 @sm:size-16">
            <svg class="size-7 @sm:size-9" aria-hidden="true" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 3 19 6v5c0 4.2-2.8 7.6-7 10-4.2-2.4-7-5.8-7-10V6l7-3Z" />
                <path d="M12 7v8m-4-4h8" />
            </svg>
        </div>
        <div class="min-w-0 flex-1">
            <p class="text-xs font-semibold tracking-widest text-amber-300 uppercase">{{ __('Character profile') }}</p>
            <h1 class="mt-1 text-2xl leading-tight font-bold wrap-anywhere text-stone-50 @sm:text-4xl">
                {{ $character->name }}
            </h1>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <span class="rounded bg-amber-400/10 px-2 py-1 text-sm font-semibold text-amber-200">
                    {{ __('Level :level', ['level' => $character->level]) }}
                </span>
                <span class="min-w-0 text-sm wrap-anywhere text-stone-200">{{ $vocationLabel }}</span>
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
                @if ($detail?->hasActualContent())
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

@if ($profileSections['outfit'] || $profileSections['equipment'])
    <div @class([
        'grid gap-3',
        '@lg:grid-cols-2' => $profileSections['outfit'] && $profileSections['equipment'],
    ])>
        @if ($profileSections['outfit'])
            <section aria-labelledby="character-outfit"
                class="min-w-0 space-y-2 rounded-lg border border-stone-700/80 bg-stone-950/45 p-4">
                <h2 id="character-outfit" class="text-lg font-semibold text-stone-100">{{ __('Outfit') }}</h2>
                @if (isset($outfit) && $outfit->hasActualContent())
                    {{ $outfit }}
                @else
                    <p class="text-sm text-stone-400">{{ __('Outfit information is not available yet.') }}</p>
                @endif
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
    </div>
@endif

<section aria-labelledby="character-death-history" class="space-y-3">
    <h2 id="character-death-history" class="text-lg font-semibold text-stone-100">{{ __('Recent deaths') }}</h2>
    @include('themes.main.partials.characters.death-history', [
        'history' => $character->recentDeaths,
        'showVictim' => false,
    ])
</section>
