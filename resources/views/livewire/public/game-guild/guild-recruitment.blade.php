@inject('recruitmentLabels', 'App\Application\GameGuild\GuildRecruitmentLabels')

<div wire:poll.10s.visible
    class="min-w-0 space-y-6" x-data="{ cancellationTrigger: null }">
    <h2 class="text-xl font-semibold wrap-anywhere text-amber-100">{{ $guild->name }}</h2>
    @if ($guild->name_hold_operation_id === null)
        <livewire:public.game-guild.guild-invitation-form :guild-id="$guildId" :key="'guild-invitation-'.$guildId" />
    @else
        <p role="status" class="text-sm text-amber-300">{{ __('This guild must change its name before making other changes.') }}</p>
    @endif
    <section class="space-y-3">
        <h3 class="font-semibold text-stone-100">{{ __('Recruitment requests') }}</h3>
        @if ($feedbackRequestId !== null && ! $requests->getCollection()->contains('id', $feedbackRequestId))
            <x-guild.feedback :$statusMessage />
        @endif
        <p class="rounded border border-amber-700/50 bg-amber-950/20 p-4 text-sm text-amber-200">
            {{ __('Guild changes complete after confirmation from the game server.') }}
        </p>
        <form wire:submit="filterRequests" novalidate class="space-y-3 rounded-lg border border-stone-700 p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block space-y-2 text-sm text-stone-300 sm:col-span-2 lg:col-span-1">
                    <span>{{ __('Search characters or actors') }}</span>
                    <input wire:model="requestQuery" maxlength="64"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                </label>
                <label class="block space-y-2 text-sm text-stone-300"><span>{{ __('Status') }}</span>
                    <select wire:model.live="requestState"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        <option value="">{{ __('All request states') }}</option>
                        @foreach (['pending', 'officer_review', 'processing', 'accepted', 'rejected', 'cancelled',
                            'expired', 'superseded'] as $state)
                            <option value="{{ $state }}">{{ __($recruitmentLabels->state($state)) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block space-y-2 text-sm text-stone-300"><span>{{ __('Type') }}</span>
                    <select wire:model.live="requestKind"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        <option value="">{{ __('All request types') }}</option>
                        <option value="application">{{ __('Application') }}</option>
                        <option value="invitation">{{ __('Invitation') }}</option>
                    </select>
                </label>
                <label class="block space-y-2 text-sm text-stone-300"><span>{{ __('Request order') }}</span>
                    <select wire:model.live="requestSort"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        @foreach (['newest' => 'Newest first', 'oldest' => 'Oldest first',
                            'updated' => 'Recently updated', 'expiring' => 'Expiring first'] as $value => $label)
                            <option value="{{ $value }}">{{ __($label) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block space-y-2 text-sm text-stone-300"><span>{{ __('Per page') }}</span>
                    <select wire:model.live="perPage"
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        @foreach ([25, 50, 100] as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach
                    </select>
                </label>
            </div>
            @foreach (['requestQuery', 'requestState', 'requestKind', 'requestSort', 'perPage'] as $field)
                @error($field)<p role="alert" class="text-sm text-red-200">{{ $message }}</p>@enderror
            @endforeach
            <div class="flex flex-wrap justify-end gap-3">
                <x-forms.primary-button type="button" wire:click="resetFilters" wire:loading.attr="disabled">
                    {{ __('Reset') }}
                </x-forms.primary-button>
                <x-forms.primary-button wire:loading.attr="disabled">{{ __('Search') }}</x-forms.primary-button>
            </div>
        </form>
        <ul class="divide-y divide-stone-700 rounded border border-stone-700">
            @forelse ($requests as $request)
                <li wire:key="recruitment-request-{{ $request->id }}" class="space-y-3 p-4 text-sm">
                    @php($character = $characters[$request->character_id] ?? null)
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        @if ($character && $character['url'])
                            <a class="font-semibold wrap-anywhere text-amber-200 hover:text-amber-100"
                                href="{{ $character['url'] }}">{{ $character['name'] }}</a>
                        @else
                            <span class="font-semibold wrap-anywhere text-stone-200">
                                {{ $character['name'] ?? __('Character unavailable') }}
                            </span>
                        @endif
                        <span class="text-xs text-stone-400">{{ __($recruitmentLabels->kind($request->kind)) }} · {{ __($recruitmentLabels->state($request->state)) }}</span>
                    </div>
                    <p class="text-xs text-stone-400">
                        {{ $request->kind === 'application' ? __('Applied on') : __('Invited on') }}:
                        <time datetime="{{ $request->created_at->toIso8601String() }}">
                            {{ $request->created_at->utc()->format('Y-m-d H:i') }} UTC
                        </time>
                    </p>
                    <x-guild.recruitment-attribution :$request />
                    <x-guild.recruitment-closure :$request />
                    @if ($request->state !== 'superseded')
                        <x-guild.admission-result :code="$request->admission_result_code" />
                    @endif
                    @if ($request->decided_at !== null)
                        <p class="text-xs text-stone-400">
                            {{ $request->state === 'superseded' ? __('No longer applicable since') : __('Decision recorded') }}:
                            <time datetime="{{ $request->decided_at->toIso8601String() }}">
                                {{ $request->decided_at->utc()->format('Y-m-d H:i') }} UTC
                            </time>
                        </p>
                    @endif
                    <p class="whitespace-pre-line wrap-anywhere text-stone-200">{{ $request->message }}</p>
                    @if ($guild->name_hold_operation_id === null && in_array($role, ['leader', 'vice_leader'])
                        && in_array($request->state, ['pending', 'officer_review']))
                        <div class="flex flex-wrap gap-3">
                            @if ($request->kind === 'application' && config('game-bridge.enabled'))
                                <x-forms.primary-button type="button" wire:loading.attr="disabled"
                                    wire:click="$dispatch('open-guild-admission', { requestId: {{ $request->id }} })">
                                    {{ __('Accept application') }}
                                </x-forms.primary-button>
                            @endif
                            @if ($request->state === 'officer_review')
                                <x-forms.primary-button type="button" wire:loading.attr="disabled"
                                    wire:click="decide({{ $request->id }}, 'approve_invitation')">
                                    {{ __('Approve invitation') }}
                                </x-forms.primary-button>
                            @endif
                            <x-forms.primary-button type="button" variant="danger" wire:loading.attr="disabled"
                                x-on:click="cancellationTrigger = $el"
                                wire:click="{{ $request->kind === 'invitation'
                                    ? 'openCancellation('.$request->id.')' : 'decide('.$request->id.', \'reject\')' }}">
                                {{ $request->kind === 'invitation' ? __('Cancel invitation') : __('Reject') }}
                            </x-forms.primary-button>
                        </div>
                    @endif
                    @if ($feedbackRequestId === $request->id)
                        <x-guild.feedback :$statusMessage />
                    @endif
                </li>
            @empty
                <li class="p-4 text-sm text-stone-400">{{ __('No recruitment requests.') }}</li>
            @endforelse
        </ul>
        {{ $requests->onEachSide(1)->links() }}
    </section>
    <livewire:public.game-guild.guild-admission-form :guild-id="$guildId" />
    <dialog wire:ignore.self
        x-effect="$wire.cancelRequestId !== null ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.closeCancellation()" x-on:close="cancellationTrigger?.focus()"
        aria-labelledby="guild-invitation-cancel-title"
        class="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-xl
            border border-amber-700/50 bg-stone-900 p-5 text-stone-100 shadow-xl backdrop:bg-black/75 sm:p-6">
        @if ($cancelRequestId !== null)
            <form wire:submit="cancelInvitation" novalidate class="space-y-5">
                <h2 id="guild-invitation-cancel-title" class="text-xl font-semibold text-amber-100">
                    {{ __('Cancel invitation') }}
                </h2>
                <label class="block space-y-2 text-sm text-stone-300"><span>{{ __('Cancel as') }}</span>
                    <select wire:model="cancelCharacterId" autofocus
                        class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 p-3">
                        <option value="">{{ __('Select character') }}</option>
                        @foreach ($cancellingCharacters as $canceller)
                            <option value="{{ $canceller->id }}">{{ $canceller->name }}</option>
                        @endforeach
                    </select>
                </label>
                <x-guild.feedback />
                <div class="flex flex-wrap justify-end gap-3">
                    <x-forms.primary-button type="button" wire:click="closeCancellation" wire:loading.attr="disabled">
                        {{ __('Close') }}
                    </x-forms.primary-button>
                    <x-forms.primary-button variant="danger" wire:loading.attr="disabled"
                        :disabled="count($cancellingCharacters) === 0">{{ __('Cancel invitation') }}</x-forms.primary-button>
                </div>
            </form>
        @endif
    </dialog>
    <a class="inline-flex min-h-11 items-center text-sm font-medium text-amber-300 transition hover:text-amber-200"
        href="{{ public_route('guilds.show', ['guildId' => $guild->id]) }}">{{ __('Back') }}</a>
</div>
