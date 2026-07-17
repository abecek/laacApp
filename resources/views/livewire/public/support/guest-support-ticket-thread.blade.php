@php
    /** @var \App\Models\Support\SupportTicket $ticket */
    /** @var bool $canReply */
    /** @var bool $captchaEnabled */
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
        <div class="rounded border border-emerald-800 bg-emerald-950/30 p-4 text-sm text-emerald-100">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ $errorMessage }}
        </div>
    @endif

    <div class="space-y-4">
        @foreach ($ticket->messages as $message)
            <article
                class="rounded border p-4 {{ $message->author_type->value === 'admin_user'
                    ? 'border-amber-900/70 bg-amber-950/20'
                    : 'border-stone-700 bg-stone-900/70' }}"
            >
                <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm font-semibold text-stone-100">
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
                    <p class="text-xs text-stone-500">
                        {{ $message->created_at?->diffForHumans() }}
                        @if ($message->edited_at !== null)
                            · edited
                        @endif
                    </p>
                </div>

                <div class="mt-3 whitespace-pre-line text-sm leading-6 text-stone-300">{{ $message->body }}</div>

                @if ($message->attachments->isNotEmpty())
                    <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($message->attachments as $attachment)
                            @if ($attachment->wasRemovedByRetention())
                                <div class="rounded border border-stone-700 bg-stone-950/80 px-3 py-2">
                                    <p class="truncate text-sm font-medium text-stone-200">
                                        {{ $attachment->original_name }}
                                    </p>
                                    <p class="mt-1 text-xs text-stone-500">
                                        Attachment existed, but was removed after retention.
                                    </p>
                                </div>
                            @else
                                <a
                                    class="block overflow-hidden rounded border border-stone-700 bg-stone-950/80 transition hover:border-amber-300"
                                    href="{{ public_route('support.thread.attachments.preview', ['ticket' => $ticket, 'token' => $threadToken, 'attachment' => $attachment->getKey()]) }}"
                                    rel="noopener noreferrer"
                                    target="_blank"
                                >
                                    <img
                                        alt="{{ $attachment->original_name }}"
                                        class="h-32 w-full bg-stone-950 object-cover"
                                        loading="lazy"
                                        src="{{ public_route('support.thread.attachments.preview', ['ticket' => $ticket, 'token' => $threadToken, 'attachment' => $attachment->getKey()]) }}"
                                    >
                                    <div class="border-t border-stone-800 px-3 py-2">
                                        <p class="truncate text-sm font-medium text-stone-200">
                                            {{ $attachment->original_name }}
                                        </p>
                                        <p class="text-xs text-stone-500">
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
        <form class="space-y-4 rounded border border-stone-700 bg-stone-900/70 p-4" wire:submit="reply">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">Add Reply</h2>

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">Message</span>
                <textarea
                    class="mt-2 min-h-32 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100 outline-none transition focus:border-amber-300"
                    wire:model="replyBody"
                ></textarea>
                @error('body')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
                @error('reply')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>

            <div class="rounded border border-dashed border-stone-700 bg-stone-950/60 p-4 text-sm text-stone-400">
                <h3 class="font-semibold text-stone-200">CAPTCHA Placeholder</h3>
                <p class="mt-2">
                    CAPTCHA integration is prepared at the backend boundary. Rate limiting protects ticket replies even
                    before a provider is enabled.
                </p>

                @if ($captchaEnabled)
                    <input type="hidden" wire:model="captchaResponse">
                    @error('captchaResponse')
                        <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                    @enderror
                @endif
            </div>

            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950 transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="reply"
            >
                Send Reply
            </button>
        </form>
    @else
        <div class="rounded border border-stone-700 bg-stone-900/70 p-4 text-sm text-stone-300">
            You cannot reply to this support ticket anymore because its status is {{ $replyBlockedStatusLabel }}.
        </div>
    @endif
</div>
