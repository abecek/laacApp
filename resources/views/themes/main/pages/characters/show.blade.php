@php
    /** @var \App\Application\GameCharacter\Data\PublicCharacterData $character */
@endphp

<article class="space-y-6">
    @include('themes.main.partials.content.back-link', [
        'url' => $backUrl,
        'label' => __('Back to character search'),
    ])

    @include('themes.main.partials.content.section-header', [
        'eyebrow' => null,
        'title' => $character->name,
        'description' => null,
    ])

    <dl class="grid gap-4 rounded border border-stone-700 bg-stone-900/80 p-5 sm:grid-cols-2">
        @if ($character->online !== null)
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">{{ __('Status') }}</dt>
                <dd class="mt-1 text-stone-100">{{ $character->online ? __('Online') : __('Offline') }}</dd>
            </div>
        @endif
        <div>
            <dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">{{ __('Level') }}</dt>
            <dd class="mt-1 text-stone-100">{{ $character->level }}</dd>
        </div>
        <div>
            <dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">{{ __('Experience') }}</dt>
            <dd class="mt-1 text-stone-100">{{ $character->experience }}</dd>
        </div>
        <div>
            <dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">{{ __('Vocation') }}</dt>
            <dd class="mt-1 text-stone-100">{{ $vocationLabel }}</dd>
        </div>
        <div>
            <dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">{{ __('Sex') }}</dt>
            <dd class="mt-1 text-stone-100">{{ $sexLabel }}</dd>
        </div>
        <div>
            <dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">{{ __('Last login') }}</dt>
            <dd class="mt-1 text-stone-100">
                {{ $lastLoginLabel }}
            </dd>
        </div>
    </dl>
</article>
