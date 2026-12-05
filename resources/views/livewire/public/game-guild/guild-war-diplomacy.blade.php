@inject('warLabels', 'App\Application\GameGuild\ViewModels\GuildWarLabels')

<section x-data class="min-w-0 space-y-4" aria-label="{{ __('War agreements') }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-laac-heading">{{ __('War agreements') }}</h2>
        @if ($declarers->isNotEmpty())
            <x-forms.primary-button type="button" wire:click="openDeclaration" x-ref="declarationTrigger"
                wire:loading.attr="disabled">
                {{ __('Declare war') }}
            </x-forms.primary-button>
        @elseif ($allowsDeclarations && $leaders->isNotEmpty())
            <p class="text-sm text-laac-muted">{{ __('You have no eligible leader in another guild.') }}</p>
        @endif
    </div>
    @if ($notice)
        <p role="status" class="laac-feedback laac-state-success p-3">
            {{ $notice }}
        </p>
    @endif
    @if (!$showDeclaration && $pendingWarAction === null)
        @foreach ($errors->all() as $error)
            <p role="alert" class="text-laac-danger-marker">{{ $error }}</p>
        @endforeach
    @endif
    @include('livewire.public.game-guild.war-declaration-dialog')
    @include('livewire.public.game-guild.war-action-dialog')
    @if ($agreements->total() === 0)
        <p class="text-sm text-laac-muted">{{ __('This guild has no war agreements.') }}</p>
    @endif
    @foreach ($agreements as $agreement)
        @php($stats = $statistics->statistics($agreement))
        <article class="laac-panel laac-panel--inset min-w-0 space-y-3">
            <div class="flex flex-wrap justify-between gap-2">
                <h3 class="flex min-w-0 flex-wrap items-center gap-2 font-semibold wrap-anywhere text-laac-accent-text">
                    <x-guild.war-side-badge side="one" />
                    <x-guild.war-participant :$agreement side="one" /> —
                    <x-guild.war-side-badge side="two" />
                    <x-guild.war-participant :$agreement side="two" />
                </h3>
                <x-guild.war-status :$agreement :tooltip-id="$this->getId().'-war-start-'.$agreement->id" />
            </div>
            <p class="text-sm text-laac-body">
                {{ __('Duration (days)') }}: {{ $agreement->terms['duration_days'] }} ·
                {{ __('Frag limit') }}: {{ $agreement->terms['frag_limit'] }} · {{ __($warLabels->mode($agreement->mode)) }}
            </p>
            <dl class="grid gap-2 text-sm text-laac-body sm:grid-cols-2">
                @foreach (['one', 'two'] as $side)
                    <div><dt class="font-semibold"><x-guild.war-participant :$agreement :$side /></dt>
                        <dd>{{ __('Kills') }}: {{ $stats[$side]['kills'] }} ·
                            {{ __('Deaths') }}: {{ $stats[$side]['deaths'] }} ·
                            <abbr title="{{ __('Kill/death ratio. Undefined when deaths are zero.') }}">K/D</abbr>:
                            {{ $stats[$side]['ratio'] }}
                        </dd>
                    </div>
                @endforeach
            </dl>
            @if ($agreement->expires_at && $agreement->state === 'proposed')
                <p class="text-xs text-laac-muted">{{ __('Proposal expires') }}:
                    {{ $agreement->expires_at->utc()->format('Y-m-d H:i') }} UTC</p>
            @endif
            @if ($agreement->scheduled_at || $agreement->started_at || $agreement->ended_at)
                <div class="grid min-w-0 grid-cols-2 gap-4 text-xs text-laac-muted">
                    <div class="min-w-0 space-y-2 wrap-anywhere" data-war-dates="scheduled">
                        @if ($agreement->scheduled_at)
                            <p>{{ __('Scheduled start') }}:
                                {{ $agreement->scheduled_at->utc()->format('Y-m-d H:i') }} UTC</p>
                            <p>{{ __('Scheduled end') }}:
                                {{ ($agreement->started_at ?? $agreement->scheduled_at)->copy()
                                    ->addDays($agreement->terms['duration_days'])->utc()->format('Y-m-d H:i') }} UTC
                            </p>
                        @endif
                    </div>
                    <div class="min-w-0 space-y-2 wrap-anywhere" data-war-dates="actual">
                        @foreach (['started_at' => 'Started', 'ended_at' => 'Ended'] as $field => $label)
                            @if ($agreement->$field)
                                <p>{{ __($label) }}: {{ $agreement->$field->utc()->format('Y-m-d H:i') }} UTC</p>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
            @if ($agreement->outcome)
                <p class="font-semibold text-laac-accent-text">{{ __('Result') }}:
                    @if (in_array($agreement->outcome, ['one', 'two'], true))
                        <x-guild.war-participant :$agreement :side="$agreement->outcome" />
                    @else
                        {{ $agreement->outcome === 'draw' ? __('Draw') : __('Unresolved') }}
                    @endif
                    ({{ __($warLabels->endReason($agreement->end_reason)) }})
                </p>
            @endif
            @if ($agreement->peace_by && $agreement->peace_expires_at?->isFuture())
                <p class="text-sm text-laac-accent-text">{{ __('Peace proposal pending') }}:
                    <x-guild.war-participant :$agreement :side="$agreement->peace_by === 1 ? 'one' : 'two'" /> ·
                    {{ $agreement->peace_expires_at->utc()->format('Y-m-d H:i') }} UTC
                </p>
            @endif
            @foreach ([1 => $agreement->guild_one_id, 2 => $agreement->guild_two_id] as $side => $actingGuildId)
                @php($leader = $leaders->firstWhere('id', $actingGuildId))
                @if ($leader !== null && in_array($agreement->state, ['proposed', 'active']))
                    <div class="space-y-2 rounded border border-laac-border/70 p-3"
                        data-war-actions="{{ $side === 1 ? 'aggressor' : 'defender' }}">
                        <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-laac-accent-text">
                            <x-guild.war-side-badge :side="$side === 1 ? 'one' : 'two'" />
                            <x-guild.war-participant :$agreement :side="$side === 1 ? 'one' : 'two'" />
                        </p>
                        <div class="flex flex-wrap gap-2">
                            @php($actions = $agreement->state === 'proposed'
                                ? ($side === 1 ? ['withdraw' => 'Withdraw'] : array_filter(['accept' => $allowsDeclarations ? 'Accept' : null, 'reject' => 'Reject']))
                                : ['peace' => 'Propose peace', 'accept_peace' => 'Accept peace',
                                    'reject_peace' => 'Reject peace', 'withdraw_peace' => 'Withdraw peace',
                                    'surrender' => 'Surrender'])
                            @foreach ($actions as $action => $label)
                                @continue($agreement->state === 'active' && str_contains($action, '_peace')
                                    && (!$agreement->peace_by || !$agreement->peace_expires_at?->isFuture()
                                        || (($action === 'withdraw_peace') !== ($agreement->peace_by === $side))))
                                @continue($action === 'peace' && $agreement->peace_by
                                    && $agreement->peace_expires_at?->isFuture())
                                <button type="button"
                                    wire:click="openWarAction({{ $agreement->id }}, {{ $leader->id }}, '{{ $action }}')"
                                    wire:loading.attr="disabled"
                                    @disabled($action === 'surrender' && ($agreement->started_at?->copy()
                                        ->addDays($agreement->terms['surrender_after_days'])->isFuture()
                                        || !in_array($agreement->terms['surrender_sides'],
                                            ['both', $side === 1 ? 'aggressor' : 'defender'])))
                                    class="min-h-11 rounded border border-laac-accent-border/40 px-3 py-2 text-sm
                                        text-laac-accent-text disabled:cursor-not-allowed disabled:opacity-40">
                                    {{ __($label) }}
                                </button>
                            @endforeach
                        </div>
                        @if ($agreement->started_at)
                            <p class="text-xs text-laac-muted">{{ __('Surrender available from') }}:
                                {{ $agreement->started_at->copy()->addDays($agreement->terms['surrender_after_days'])
                                    ->utc()->format('Y-m-d H:i') }} UTC
                            </p>
                        @endif
                    </div>
                @endif
            @endforeach
        </article>
    @endforeach
    {{ $agreements->onEachSide(1)->links() }}
</section>
