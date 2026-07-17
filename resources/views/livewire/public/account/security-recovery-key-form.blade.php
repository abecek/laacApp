<div class="space-y-4">
    <dl class="space-y-3 text-sm">
        <div class="flex justify-between gap-4">
            <dt class="text-stone-400">Status</dt>
            <dd class="text-right text-stone-100">
                @if ($pendingRecoveryKeyChange !== null)
                    Change pending
                @elseif ($hasActiveRecoveryKey)
                    Generated
                @else
                    Not generated
                @endif
            </dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-stone-400">Generated at</dt>
            <dd class="text-right text-stone-100">
                {{ $recoveryKeyGeneratedAt?->format('Y-m-d H:i:s T') ?? 'Not available' }}
            </dd>
        </div>
        @if ($pendingRecoveryKeyChange !== null)
            <div class="flex justify-between gap-4">
                <dt class="text-stone-400">Requested at</dt>
                <dd class="text-right text-stone-100">
                    {{ $pendingRecoveryKeyChange->requested_at->format('Y-m-d H:i:s T') }}
                </dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-stone-400">New recovery key</dt>
                <dd class="text-right text-stone-100">
                    Will be generated at {{ $pendingRecoveryKeyChange->activates_at->format('Y-m-d H:i:s T') }}
                </dd>
            </div>
        @endif
    </dl>

    @if ($statusMessage !== null)
        <div class="rounded border border-emerald-700 bg-emerald-950/40 p-3 text-sm text-emerald-200">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="rounded border border-red-700 bg-red-950/40 p-3 text-sm text-red-200">
            {{ $errorMessage }}
        </div>
    @endif

    @error('recoveryKey')
        <div class="rounded border border-red-700 bg-red-950/40 p-3 text-sm text-red-200">
            {{ $message }}
        </div>
    @enderror

    @if ($generatedRecoveryKey !== null)
        <div
            class="rounded border border-amber-400 bg-amber-950/40 p-4"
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
            <h3 class="text-sm font-semibold uppercase tracking-wide text-amber-200">Store This Recovery Key Now</h3>
            <p class="mt-2 text-sm text-stone-200">
                This is the only time this recovery key will be shown. Store it offline before leaving this page.
            </p>
            <div class="mt-4 rounded border border-stone-700 bg-stone-950 p-4 font-mono text-lg text-amber-100">
                {{ $generatedRecoveryKey }}
            </div>
            <div class="mt-4 flex flex-wrap gap-3">
                <button
                    class="rounded border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-200
                        hover:bg-amber-300 hover:text-stone-950"
                    type="button"
                    x-on:click="
                        navigator.clipboard.writeText(@js($generatedRecoveryKey));
                        copied = true;
                        setTimeout(() => copied = false, 2000);
                    "
                    x-text="copied ? 'Copied' : 'Copy'"
                ></button>
                <button
                    class="rounded border border-stone-600 px-3 py-2 text-sm text-stone-200 hover:border-amber-300
                        hover:text-amber-300 disabled:cursor-not-allowed disabled:opacity-60
                        disabled:hover:border-stone-600 disabled:hover:text-stone-200"
                    type="button"
                    x-bind:disabled="! hideAvailable"
                    wire:click="hideGeneratedKey"
                >
                    <span x-show="! hideAvailable" x-text="`Hide available in ${hideCountdown}s`"></span>
                    <span x-cloak x-show="hideAvailable">Hide recovery key</span>
                </button>
            </div>
        </div>
    @endif

    @if (! $hasActiveRecoveryKey)
        <button
            class="rounded border border-amber-300 px-4 py-2 text-sm font-semibold text-amber-200 hover:bg-amber-300
                hover:text-stone-950"
            type="button"
            wire:click="confirmInitialGeneration"
            wire:loading.attr="disabled"
        >
            Generate recovery key
        </button>
    @elseif ($pendingRecoveryKeyChange !== null)
        <div class="rounded border border-amber-700 bg-stone-950/60 p-4 text-sm text-stone-200">
            <p class="font-semibold text-amber-200">Recovery key change pending</p>
            <p class="mt-2">
                New recovery key will be generated at
                {{ $pendingRecoveryKeyChange->activates_at->format('Y-m-d H:i:s T') }}.
            </p>
            <p class="mt-2 text-stone-400">
                Your current recovery key remains active until then. You cannot cancel this process yourself.
            </p>
            @if ($openCancellationSupportTicket !== null)
                <a
                    class="mt-4 inline-block rounded border border-amber-300 px-3 py-2 text-sm text-amber-200
                        hover:bg-amber-300 hover:text-stone-950"
                    href="{{ public_route('account.support.show', $openCancellationSupportTicket) }}"
                >
                    View existing security ticket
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
                        class="rounded border border-red-400 px-3 py-2 text-sm text-red-200 hover:bg-red-400
                            hover:text-stone-950"
                        type="button"
                        x-on:click="showReportConfirm = true"
                    >
                        This was not me
                    </button>

                    <div
                        class="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/80 px-4"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="report-recovery-key-change-title"
                        style="display: none;"
                        x-show="showReportConfirm"
                        x-on:keydown.escape.window="showReportConfirm = false"
                    >
                        <div class="w-full max-w-lg rounded border border-stone-700 bg-stone-900 p-5 shadow-xl">
                            <h3 id="report-recovery-key-change-title" class="text-base font-semibold text-red-200">
                                Report recovery key change?
                            </h3>
                            <p class="mt-3 text-sm text-stone-300">
                                A security ticket will be created for the administration team. Admins can review this
                                report and stop the pending recovery key change if it was not requested by you.
                            </p>
                            <div class="mt-5 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                                <button
                                    class="rounded border border-stone-600 px-4 py-2 text-sm font-semibold
                                        text-stone-200 hover:border-stone-400"
                                    type="button"
                                    x-on:click="showReportConfirm = false"
                                >
                                    Cancel
                                </button>
                                <button
                                    class="rounded border border-red-400 bg-red-400 px-4 py-2 text-sm font-semibold
                                        text-stone-950 hover:bg-red-300"
                                    type="button"
                                    x-on:click="$refs.reportRecoveryKeyChangeForm.submit()"
                                >
                                    Yes, create support ticket
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    @elseif ($recoveryKeyChangeMode === 'enabled' && $changeAvailableAt !== null)
        <div class="rounded border border-stone-700 bg-stone-950/60 p-4 text-sm text-stone-300">
            You can request a recovery key change after {{ $changeAvailableAt->format('Y-m-d H:i:s T') }}.
        </div>
    @elseif ($recoveryKeyChangeMode === 'enabled')
        <button
            class="rounded border border-stone-600 px-4 py-2 text-sm font-semibold text-stone-200 hover:border-amber-300
                hover:text-amber-300"
            type="button"
            wire:click="requestChange"
            wire:loading.attr="disabled"
        >
            Request recovery key change
        </button>
    @elseif ($recoveryKeyChangeMode === 'shop')
        <div class="rounded border border-stone-700 bg-stone-950/60 p-4 text-sm text-stone-300">
            Recovery key changes will be available through the item shop in a future milestone.
        </div>
    @else
        <div class="rounded border border-stone-700 bg-stone-950/60 p-4 text-sm text-stone-300">
            Recovery key changes are currently disabled.
        </div>
    @endif

    @if ($showConfirm)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/80 px-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="generate-recovery-key-title"
        >
            <div class="w-full max-w-lg rounded border border-stone-700 bg-stone-900 p-5 shadow-xl">
                <h3 id="generate-recovery-key-title" class="text-base font-semibold text-amber-200">
                    Generate recovery key?
                </h3>
                <p class="mt-3 text-sm text-stone-300">
                    The recovery key will be shown only once. Store it offline before leaving this page.
                    A security notification email will be sent to your account email address.
                </p>
                <div class="mt-5 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button
                        class="rounded border border-stone-600 px-4 py-2 text-sm font-semibold text-stone-200
                            hover:border-stone-400"
                        type="button"
                        wire:click="cancelInitialGeneration"
                    >
                        Cancel
                    </button>
                    <button
                        class="rounded border border-amber-300 bg-amber-300 px-4 py-2 text-sm font-semibold
                            text-stone-950 hover:bg-amber-200"
                        type="button"
                        wire:click="generateInitial"
                        wire:loading.attr="disabled"
                    >
                        Yes, generate recovery key
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
