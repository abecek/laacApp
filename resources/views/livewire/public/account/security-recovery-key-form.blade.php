<div class="space-y-4">
    <dl class="space-y-3 text-sm">
        <div class="flex justify-between gap-4">
            <dt class="text-laac-muted">{{ __('Status') }}</dt>
            <dd class="text-right text-laac-text">
                @if ($pendingRecoveryKeyChange !== null)
                    {{ __('Change pending') }}
                @elseif ($hasActiveRecoveryKey)
                    {{ __('Generated') }}
                @else
                    {{ __('Not generated') }}
                @endif
            </dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-laac-muted">{{ __('Generated at') }}</dt>
            <dd class="text-right text-laac-text">
                {{ $recoveryKeyGeneratedAt?->format('Y-m-d H:i:s T') ?? __('Not available') }}
            </dd>
        </div>
        @if ($pendingRecoveryKeyChange !== null)
            <div class="flex justify-between gap-4">
                <dt class="text-laac-muted">{{ __('Requested at') }}</dt>
                <dd class="text-right text-laac-text">
                    {{ $pendingRecoveryKeyChange->requested_at->format('Y-m-d H:i:s T') }}
                </dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-laac-muted">{{ __('New recovery key') }}</dt>
                <dd class="text-right text-laac-text">
                    {{ __('Will be generated at :date', ['date' => $pendingRecoveryKeyChange->activates_at->format('Y-m-d H:i:s T')]) }}
                </dd>
            </div>
        @endif
    </dl>

    @if ($statusMessage !== null)
        <div class="laac-feedback laac-state-success p-3 text-sm">
            {{ __($statusMessage) }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-3 text-sm">
            {{ __($errorMessage) }}
        </div>
    @endif

    @error('recoveryKey')
        <div class="laac-feedback laac-state-danger p-3 text-sm">
            {{ $message }}
        </div>
    @enderror

    @if ($generatedRecoveryKey !== null)
        <div
            class="rounded border border-laac-accent-strong bg-laac-accent-surface/40 p-4"
            x-data="{
                copied: false,
                hideCountdown: 10,
                hideAvailable: false,
                startHideCountdown() {
                    this.hideCountdown = 10;
                    this.hideAvailable = false;

                    const timer = setInterval(() => {
                        this.hideCountdown -= 1;

                        if (this.hideCountdown <= 0) {
                            this.hideCountdown = 0;
                            this.hideAvailable = true;
                            clearInterval(timer);
                        }
                    }, 1000);
                },
            }"
            x-init="startHideCountdown()"
        >
            <h3 class="laac-section-label text-laac-accent-text">{{ __('Store This Recovery Key Now') }}</h3>
            <p class="mt-2 text-sm text-laac-strong">
                {{ __('This is the only time this recovery key will be shown. Store it offline before leaving this page.') }}
            </p>
            <div class="laac-panel laac-panel--inset mt-4 font-mono text-lg text-laac-accent-heading">
                {{ $generatedRecoveryKey }}
            </div>
            <div class="mt-4 flex flex-wrap gap-3">
                <button
                    class="rounded border border-laac-accent px-3 py-2 text-sm font-semibold text-laac-accent-text
                        hover:bg-laac-accent hover:text-laac-on-accent"
                    type="button"
                    x-on:click="
                        navigator.clipboard.writeText(@js($generatedRecoveryKey));
                        copied = true;
                        setTimeout(() => copied = false, 2000);
                    "
                    x-text="copied ? @js(__('Copied')) : @js(__('Copy'))"
                ></button>
                <button
                    class="rounded border border-laac-border-strong px-3 py-2 text-sm text-laac-strong hover:border-laac-accent
                        hover:text-laac-accent disabled:cursor-not-allowed disabled:opacity-60
                        disabled:hover:border-laac-border-strong disabled:hover:text-laac-strong"
                    type="button"
                    x-bind:disabled="! hideAvailable"
                    wire:click="hideGeneratedKey"
                >
                    <span x-show="! hideAvailable" x-text="@js(__('Hide available in :seconds s')).replace(':seconds', hideCountdown)"></span>
                    <span x-cloak x-show="hideAvailable">{{ __('Hide recovery key') }}</span>
                </button>
            </div>
        </div>
    @endif

    @if (! $hasActiveRecoveryKey)
        <button
            class="rounded border border-laac-accent px-4 py-2 text-sm font-semibold text-laac-accent-text hover:bg-laac-accent
                hover:text-laac-on-accent"
            type="button"
            wire:click="confirmInitialGeneration"
            wire:loading.attr="disabled"
        >
            {{ __('Generate recovery key') }}
        </button>
    @elseif ($pendingRecoveryKeyChange !== null)
        <div class="rounded border border-laac-accent-border-muted bg-laac-canvas/60 p-4 text-sm text-laac-strong">
            <p class="font-semibold text-laac-accent-text">{{ __('Recovery key change pending') }}</p>
            <p class="mt-2">
                {{ __('New recovery key will be generated at :date.', ['date' => $pendingRecoveryKeyChange->activates_at->format('Y-m-d H:i:s T')]) }}
            </p>
            <p class="mt-2 text-laac-muted">
                {{ __('Your current recovery key remains active until then. You cannot cancel this process yourself.') }}
            </p>
            @if ($openCancellationSupportTicket !== null)
                <a
                    class="mt-4 inline-block rounded border border-laac-accent px-3 py-2 text-sm text-laac-accent-text
                        hover:bg-laac-accent hover:text-laac-on-accent"
                    href="{{ public_route('account.support.show', $openCancellationSupportTicket) }}"
                >
                    {{ __('View existing security ticket') }}
                </a>
            @elseif ($pendingRecoveryKeyChange->cancellation_support_ticket_id === null)
                <form
                    x-data="{ showReportConfirm: false }"
                    x-ref="reportRecoveryKeyChangeForm"
                    class="mt-4"
                    action="{{ public_route('account.security.recovery-key-change.report', $pendingRecoveryKeyChange) }}"
                    method="POST"
                >
                    @csrf
                    <button
                        class="rounded border border-laac-destructive-fill px-3 py-2 text-sm text-laac-destructive-text hover:bg-laac-destructive-fill
                            hover:text-laac-on-destructive"
                        type="button"
                        x-on:click="showReportConfirm = true"
                    >
                        {{ __('This was not me') }}
                    </button>

                    <div
                        class="fixed inset-0 z-50 flex items-center justify-center bg-laac-canvas/80 px-4"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="report-recovery-key-change-title"
                        style="display: none;"
                        x-show="showReportConfirm"
                        x-on:keydown.escape.window="showReportConfirm = false"
                    >
                        <div class="laac-panel w-full max-w-lg p-5 shadow-xl">
                            <h3 id="report-recovery-key-change-title" class="text-base font-semibold text-laac-danger-text">
                                {{ __('Report recovery key change?') }}
                            </h3>
                            <p class="mt-3 text-sm text-laac-body">
                                {{ __('A security ticket will be created for the administration team. Admins can review this report and stop the pending recovery key change if it was not requested by you.') }}
                            </p>
                            <div class="mt-5 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                                <button
                                    class="rounded border border-laac-border-strong px-4 py-2 text-sm font-semibold
                                        text-laac-strong hover:border-laac-border-emphasis"
                                    type="button"
                                    x-on:click="showReportConfirm = false"
                                >
                                    {{ __('Cancel') }}
                                </button>
                                <button
                                    class="rounded border border-laac-destructive-fill bg-laac-destructive-fill px-4 py-2 text-sm font-semibold
                                        text-laac-on-destructive hover:bg-laac-destructive-hover"
                                    type="button"
                                    x-on:click="$refs.reportRecoveryKeyChangeForm.submit()"
                                >
                                    {{ __('Yes, create support ticket') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    @elseif ($recoveryKeyChangeMode === 'enabled' && $changeAvailableAt !== null)
        <div class="laac-panel laac-panel--inset text-sm text-laac-body">
            {{ __('You can request a recovery key change after :date.', ['date' => $changeAvailableAt->format('Y-m-d H:i:s T')]) }}
        </div>
    @elseif ($recoveryKeyChangeMode === 'enabled')
        <button
            class="rounded border border-laac-border-strong px-4 py-2 text-sm font-semibold text-laac-strong hover:border-laac-accent
                hover:text-laac-accent"
            type="button"
            wire:click="requestChange"
            wire:loading.attr="disabled"
        >
            {{ __('Request recovery key change') }}
        </button>
    @elseif ($recoveryKeyChangeMode === 'shop')
        <div class="laac-panel laac-panel--inset text-sm text-laac-body">
            {{ __('Recovery key changes will be available through the item shop in a future milestone.') }}
        </div>
    @else
        <div class="laac-panel laac-panel--inset text-sm text-laac-body">
            {{ __('Recovery key changes are currently disabled.') }}
        </div>
    @endif

    @if ($showConfirm)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-laac-canvas/80 px-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="generate-recovery-key-title"
        >
            <div class="laac-panel w-full max-w-lg p-5 shadow-xl">
                <h3 id="generate-recovery-key-title" class="text-base font-semibold text-laac-accent-text">
                    {{ __('Generate recovery key?') }}
                </h3>
                <p class="mt-3 text-sm text-laac-body">
                    {{ __('The recovery key will be shown only once. Store it offline before leaving this page. A security notification email will be sent to your account email address.') }}
                </p>
                <div class="mt-5 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button
                        class="rounded border border-laac-border-strong px-4 py-2 text-sm font-semibold text-laac-strong
                            hover:border-laac-border-emphasis"
                        type="button"
                        wire:click="cancelInitialGeneration"
                    >
                        {{ __('Cancel') }}
                    </button>
                    <button
                        class="laac-button"
                        type="button"
                        wire:click="generateInitial"
                        wire:loading.attr="disabled"
                    >
                        {{ __('Yes, generate recovery key') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
