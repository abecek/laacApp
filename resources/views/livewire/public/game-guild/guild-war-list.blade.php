<div class="space-y-5">
    <p class="rounded border border-amber-700/50 bg-amber-950/20 p-4 text-sm text-amber-200">
        {{ __('War proposals are stored in LAAC. Runtime changes require compatible TFS war handlers.') }}
    </p>
    <ul class="divide-y divide-stone-700 rounded border border-stone-700">
        @forelse ($wars as $war)
            <li class="p-4">
                <a class="font-semibold wrap-anywhere text-amber-300 hover:text-amber-200"
                    href="{{ public_route('guilds.war', ['warId' => $war->id]) }}">
                    {{ $war->data['name1'] }} — {{ $war->data['name2'] }}
                </a>
                <span class="mt-1 block text-sm text-stone-400">{{ __($war->state) }}</span>
            </li>
        @empty
            <li class="p-4 text-stone-400">{{ __('No recorded wars.') }}</li>
        @endforelse
    </ul>
    {{ $wars->onEachSide(1)->links() }}
    <a href="{{ public_route('guilds.index') }}" class="inline-flex min-h-11 items-center text-sm font-medium
        text-amber-300 transition hover:text-amber-200">{{ __('Back') }}</a>
</div>
