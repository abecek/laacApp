<header class="border-b border-laac-border-soft bg-laac-canvas">
    <div @class([
        'mx-auto flex w-full max-w-7xl flex-col justify-end px-4',
        'py-4 lg:min-h-64 lg:py-8' => $prioritizeMainContent ?? false,
        'min-h-64 py-8' => !($prioritizeMainContent ?? false),
    ])>
        <div class="max-w-3xl">
            <p @class([
                'laac-section-label',
                'hidden lg:block' => $prioritizeMainContent ?? false,
            ])>
                {{ __('Public theme foundation') }}
            </p>
            @if ($prioritizeMainContent ?? false)
                <p class="text-lg font-bold text-laac-heading lg:mt-3 lg:text-5xl">LAAC Account Maker</p>
            @else
                <h1 class="mt-3 text-4xl font-bold text-laac-heading sm:text-5xl">LAAC Account Maker</h1>
            @endif
            <p @class([
                'mt-4 max-w-2xl text-base leading-7 text-laac-body',
                'hidden lg:block' => $prioritizeMainContent ?? false,
            ])>
                {{ __('Placeholder header area reserved for future server logo, artwork, and public portal identity.') }}
            </p>
        </div>
    </div>
</header>
