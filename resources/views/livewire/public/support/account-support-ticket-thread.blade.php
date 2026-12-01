@use('App\Application\Support\SupportTicketLabels')

@php
    /** @var \App\Models\Support\SupportTicket $ticket */
    /** @var bool $allowsAttachments */
    /** @var int $attachmentMaxFiles */
    /** @var int $attachmentMaxFileSizeBytes */
    /** @var bool $canReply */
    /** @var bool $showAdminNickname */
    /** @var int|null $editableMessageId */
    $categoryLabel = __(SupportTicketLabels::category($ticket->category));
    $statusLabel = __(SupportTicketLabels::status($ticket->status));
    $locale = app()->getLocale();
@endphp

<div
    class="space-y-6"
    x-data
    x-on:account-support-thread-feedback.window="$nextTick(() => { const target = $refs.supportThreadFeedbackAnchor; if (target) { const top = target.getBoundingClientRect().top + window.scrollY - 96; window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' }); } })"
>
    <div x-ref="supportThreadFeedbackAnchor"></div>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <header>
            <p class="text-sm font-semibold uppercase tracking-wide text-laac-accent">{{ $ticket->reference() }}</p>
            <h2 class="mt-3 text-2xl font-bold text-laac-heading">{{ $ticket->subject }}</h2>

            <x-support.ticket-badges :$categoryLabel :$statusLabel class="mt-4" />
        </header>

        <a
            class="laac-link inline-flex items-center rounded border border-laac-border bg-laac-surface/70 px-4 py-2
                text-sm font-semibold text-laac-text transition hover:border-laac-accent hover:text-laac-accent-text"
            href="{{ public_route('account.support.index') }}"
        >
            {{ __('Back to tickets') }}
        </a>
    </div>

    @if ($statusMessage !== null)
        <div class="laac-feedback laac-state-success p-4 text-sm">
            {{ __($statusMessage) }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="laac-feedback laac-state-danger p-4 text-sm">
            {{ __($errorMessage) }}
        </div>
    @endif

    <div class="space-y-4">
        @foreach ($ticket->messages as $message)
            <article
                class="rounded border p-4 {{ $message->author_type->value === 'admin_user'
                    ? 'border-laac-accent-border-muted/70 bg-laac-accent-surface/20'
                    : 'border-laac-border bg-laac-surface/70' }}"
            >
                <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm font-semibold text-laac-text">
                        @if ($message->author_type->value === 'admin_user')
                            @if ($showAdminNickname && $message->authorAdminUser?->nickname)
                                {{ $message->authorAdminUser->nickname }}
                            @else
                                {{ __('Support staff') }}
                            @endif
                        @elseif ($message->author_type->value === 'external_security_reporter')
                            {{ __('External security reporter') }}
                        @else
                            {{ __('You') }}
                        @endif
                    </p>
                    <p class="text-xs text-laac-dim">
                        {{ SupportTicketLabels::relativeTime($message->created_at, $locale) }}
                        @if ($message->edited_at !== null)
                            · {{ __('edited') }}
                        @endif
                    </p>
                </div>

                <div class="mt-3 whitespace-pre-line text-sm leading-6 text-laac-body">{{ $message->body }}</div>

                @if ($editableMessageId === $message->getKey())
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button
                            class="rounded border border-laac-border bg-laac-canvas/70 px-3 py-1.5 text-xs font-semibold text-laac-strong transition hover:border-laac-accent hover:text-laac-accent-heading"
                            type="button"
                            wire:click="startEditingLastMessage({{ $message->getKey() }})"
                        >
                            {{ __('Edit my last reply') }}
                        </button>
                    </div>
                @endif

                @if ($message->attachments->isNotEmpty())
                    <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($message->attachments as $attachment)
                            @if ($attachment->wasRemovedByRetention())
                                <div class="laac-panel laac-panel--inset px-3 py-2">
                                    <p class="truncate text-sm font-medium text-laac-strong">
                                        {{ $attachment->original_name }}
                                    </p>
                                    <p class="mt-1 text-xs text-laac-dim">
                                        {{ __('Attachment existed, but was removed after retention.') }}
                                    </p>
                                </div>
                            @else
                                <a
                                    class="block overflow-hidden rounded border border-laac-border bg-laac-canvas/80 transition hover:border-laac-accent"
                                    href="{{ public_route('account.support.attachments.preview', ['attachment' => $attachment->getKey()]) }}"
                                    rel="noopener noreferrer"
                                    target="_blank"
                                >
                                    <img
                                        alt="{{ $attachment->original_name }}"
                                        class="h-32 w-full bg-laac-canvas object-cover"
                                        loading="lazy"
                                        src="{{ public_route('account.support.attachments.preview', ['attachment' => $attachment->getKey()]) }}"
                                    >
                                    <div class="border-t border-laac-border-soft px-3 py-2">
                                        <p class="truncate text-sm font-medium text-laac-strong">
                                            {{ $attachment->original_name }}
                                        </p>
                                        <p class="text-xs text-laac-dim">
                                            {{ number_format($attachment->size_bytes / 1024, 1) }} KB
                                        </p>
                                    </div>
                                </a>
                            @endif
                        @endforeach
                    </div>
                @endif
            </article>
        @endforeach
    </div>

    @if ($editingMessageId !== null)
        <form class="laac-panel space-y-4" wire:submit="saveEdit">
            <h2 class="laac-section-label">{{ __('Edit Last Message') }}</h2>

            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Message') }}</span>
                <textarea
                    class="laac-field mt-2 min-h-32 w-full"
                    wire:model="editingBody"
                ></textarea>
                @error('body')
                    <span class="laac-field-error mt-2">{{ __($message) }}</span>
                @enderror
            </label>

            <div class="flex flex-wrap gap-3">
                <button
                    class="laac-button"
                    type="submit"
                >
                    {{ __('Save Changes') }}
                </button>
                <button
                    class="rounded border border-laac-border bg-laac-canvas/70 px-4 py-2 text-sm font-semibold text-laac-strong transition hover:border-laac-border-emphasis hover:text-laac-heading"
                    type="button"
                    wire:click="cancelEditing"
                >
                    {{ __('Cancel') }}
                </button>
            </div>
        </form>
    @endif

    @if ($canReply)
        <form class="laac-panel space-y-4" wire:submit="reply">
            <h2 class="laac-section-label">{{ __('Add Reply') }}</h2>

            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Message') }}</span>
                <textarea
                    class="laac-field mt-2 min-h-32 w-full"
                    wire:model="replyBody"
                ></textarea>
                @error('body')
                    <span class="laac-field-error mt-2">{{ __($message) }}</span>
                @enderror
                @error('reply')
                    <span class="laac-field-error mt-2">{{ __($message) }}</span>
                @enderror
            </label>

            <div class="rounded border border-laac-border-soft bg-laac-canvas/70 p-4">
                <h3 class="laac-section-label">{{ __('Screenshots') }}</h3>

                @if ($allowsAttachments)
                    <input
                        class="mt-4 block w-full text-sm text-laac-strong file:mr-4 file:rounded file:border-0
                            file:cursor-pointer file:bg-laac-accent-strong file:px-4 file:py-2 file:font-semibold file:text-laac-on-accent
                            hover:file:bg-laac-accent"
                        type="file"
                        wire:model="attachmentFiles"
                        accept="image/png,image/jpeg,image/webp,image/gif"
                        multiple
                    >
                    <p class="mt-2 text-xs text-laac-dim">
                        {{ __('Up to :count image files, :size each.', [
                            'count' => $attachmentMaxFiles,
                            'size' => \App\Support\FileSize::compact($attachmentMaxFileSizeBytes),
                        ]) }}
                    </p>
                    <p class="mt-2 text-xs text-laac-muted" wire:loading wire:target="attachmentFiles">
                        {{ __('Uploading screenshots...') }}
                    </p>

                    @if ($attachmentFiles !== [])
                        <div class="mt-4 rounded border border-laac-border-soft bg-laac-surface/60">
                            <ul class="divide-y divide-laac-border-soft">
                                @foreach ($attachmentFiles as $attachmentIndex => $attachmentFile)
                                    <li class="flex items-center justify-between gap-3 px-3 py-2 text-sm text-laac-strong">
                                        <div class="min-w-0">
                                            <p class="truncate font-medium">
                                                {{ $attachmentFile->getClientOriginalName() }}
                                            </p>
                                            <p class="text-xs text-laac-dim">
                                                {{ number_format(((int) ($attachmentFile->getSize() ?? 0)) / 1024, 1) }} KB
                                            </p>
                                        </div>

                                        <button
                                            class="shrink-0 text-xs font-semibold text-laac-danger-marker transition hover:text-laac-danger-text"
                                            type="button"
                                            wire:click="removeAttachment({{ $attachmentIndex }})"
                                        >
                                            {{ __('Remove') }}
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @else
                    <p class="mt-4 text-sm text-laac-muted">
                        {{ __('Support attachments are currently disabled.') }}
                    </p>
                @endif

                @error('attachmentFiles')
                    <span class="laac-field-error mt-2">{{ __($message) }}</span>
                @enderror

                @error('attachmentFiles.*')
                    <span class="laac-field-error mt-2">{{ __($message) }}</span>
                @enderror
            </div>

            <x-human-challenge
                :purpose="\App\Domain\Security\HumanChallengePurpose::SupportTicketReplyAccount"
                livewire
            />

            <button
                class="laac-button"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="reply,attachmentFiles"
            >
                {{ __('Send Reply') }}
            </button>
        </form>
    @else
        <div class="laac-panel text-sm text-laac-body">
            {{ __('You cannot reply to this support ticket anymore because its status is :status.', [
                'status' => $statusLabel,
            ]) }}
        </div>
    @endif
</div>
