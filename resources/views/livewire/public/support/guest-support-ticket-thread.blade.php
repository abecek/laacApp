@php
    /** @var \App\Models\Support\SupportTicket $ticket */
    /** @var bool $canReply */
    /** @var bool $showAdminNickname */
    /** @var string $threadToken */
    $replyBlockedStatusLabel = \Illuminate\Support\Str::headline($ticket->status->value);
@endphp

<div
    class="space-y-6"
    x-data
    x-on:guest-support-thread-feedback.window="$nextTick(() => { const target = $refs.supportThreadFeedbackAnchor; if (target) { const top = target.getBoundingClientRect().top + window.scrollY - 96; window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' }); } })"
>
    <div x-ref="supportThreadFeedbackAnchor"></div>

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
                                Support staff
                            @endif
                        @else
                            You
                        @endif
                    </p>
                    <p class="text-xs text-laac-dim">
                        {{ $message->created_at?->diffForHumans() }}
                        @if ($message->edited_at !== null)
                            · edited
                        @endif
                    </p>
                </div>

                <div class="mt-3 whitespace-pre-line text-sm leading-6 text-laac-body">{{ $message->body }}</div>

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
                                    href="{{ public_route('support.thread.attachments.preview', ['ticket' => $ticket, 'token' => $threadToken, 'attachment' => $attachment->getKey()]) }}"
                                    rel="noopener noreferrer"
                                    target="_blank"
                                >
                                    <img
                                        alt="{{ $attachment->original_name }}"
                                        class="h-32 w-full bg-laac-canvas object-cover"
                                        loading="lazy"
                                        src="{{ public_route('support.thread.attachments.preview', ['ticket' => $ticket, 'token' => $threadToken, 'attachment' => $attachment->getKey()]) }}"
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
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
                @error('reply')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>

            <x-human-challenge
                :purpose="\App\Domain\Security\HumanChallengePurpose::SupportTicketReplyGuest"
                livewire
            />

            <button
                class="laac-button"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="reply"
            >
                {{ __('Send Reply') }}
            </button>
        </form>
    @else
        <div class="laac-panel text-sm text-laac-body">
            {{ __('You cannot reply to this support ticket anymore because its status is :status.', ['status' => __($replyBlockedStatusLabel)]) }}
        </div>
    @endif
</div>
