<header class="border-b border-stone-800 bg-stone-950">
    <div @class([
        'mx-auto flex w-full max-w-7xl flex-col justify-end px-4',
        'py-4 lg:min-h-64 lg:py-8' => $prioritizeMainContent ?? false,
        'min-h-64 py-8' => !($prioritizeMainContent ?? false),
    ])>
        <div class="max-w-3xl">
            <p @class([
                'text-sm font-semibold uppercase tracking-wide text-amber-300',
                'hidden lg:block' => $prioritizeMainContent ?? false,
            ])>
                {{ __('Public theme foundation') }}
            </p>
            @if ($prioritizeMainContent ?? false)
                <p class="text-lg font-bold text-white lg:mt-3 lg:text-5xl">LAAC Account Maker</p>
            @else
                <h1 class="mt-3 text-4xl font-bold text-white sm:text-5xl">LAAC Account Maker</h1>
            @endif
            <p @class([
                'mt-4 max-w-2xl text-base leading-7 text-stone-300',
                'hidden lg:block' => $prioritizeMainContent ?? false,
            ])>
                {{ __('Placeholder header area reserved for future server logo, artwork, and public portal identity.') }}
            </p>
        </div>
    </div>
</header>
