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
            <p class="text-sm font-semibold uppercase tracking-wide text-amber-300">{{ $ticket->reference() }}</p>
            <h2 class="mt-3 text-2xl font-bold text-white">{{ $ticket->subject }}</h2>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full border border-stone-700 bg-stone-900/80 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-stone-200">
                    {{ $categoryLabel }}
                </span>
                <span class="text-sm text-stone-500">•</span>
                <span class="inline-flex items-center rounded-full border border-amber-800/80 bg-amber-950/40 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-amber-200">
                    {{ $statusLabel }}
                </span>
            </div>
        </header>

        <a
            class="inline-flex items-center rounded border border-stone-700 bg-stone-900/70 px-4 py-2 text-sm font-semibold text-stone-100 transition hover:border-amber-300 hover:text-amber-200"
            href="{{ public_route('account.support.index') }}"
        >
            {{ __('Back to tickets') }}
        </a>
    </div>

    @if ($statusMessage !== null)
        <div class="rounded border border-emerald-800 bg-emerald-950/30 p-4 text-sm text-emerald-100">
            {{ __($statusMessage) }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100">
            {{ __($errorMessage) }}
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
                                {{ __('Support staff') }}
                            @endif
                        @elseif ($message->author_type->value === 'external_security_reporter')
                            {{ __('External security reporter') }}
                        @else
                            {{ __('You') }}
                        @endif
                    </p>
                    <p class="text-xs text-stone-500">
                        {{ SupportTicketLabels::relativeTime($message->created_at, $locale) }}
                        @if ($message->edited_at !== null)
                            · {{ __('edited') }}
                        @endif
                    </p>
                </div>

                <div class="mt-3 whitespace-pre-line text-sm leading-6 text-stone-300">{{ $message->body }}</div>

                @if ($editableMessageId === $message->getKey())
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button
                            class="rounded border border-stone-700 bg-stone-950/70 px-3 py-1.5 text-xs font-semibold text-stone-200 transition hover:border-amber-300 hover:text-amber-100"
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
                                <div class="rounded border border-stone-700 bg-stone-950/80 px-3 py-2">
                                    <p class="truncate text-sm font-medium text-stone-200">
                                        {{ $attachment->original_name }}
                                    </p>
                                    <p class="mt-1 text-xs text-stone-500">
                                        {{ __('Attachment existed, but was removed after retention.') }}
                                    </p>
                                </div>
                            @else
                                <a
                                    class="block overflow-hidden rounded border border-stone-700 bg-stone-950/80 transition hover:border-amber-300"
                                    href="{{ public_route('account.support.attachments.preview', ['attachment' => $attachment->getKey()]) }}"
                                    rel="noopener noreferrer"
                                    target="_blank"
                                >
                                    <img
                                        alt="{{ $attachment->original_name }}"
                                        class="h-32 w-full bg-stone-950 object-cover"
                                        loading="lazy"
                                        src="{{ public_route('account.support.attachments.preview', ['attachment' => $attachment->getKey()]) }}"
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

    @if ($editingMessageId !== null)
        <form class="space-y-4 rounded border border-stone-700 bg-stone-900/70 p-4" wire:submit="saveEdit">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">{{ __('Edit Last Message') }}</h2>

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">{{ __('Message') }}</span>
                <textarea
                    class="mt-2 min-h-32 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100 outline-none transition focus:border-amber-300"
                    wire:model="editingBody"
                ></textarea>
                @error('body')
                    <span class="mt-2 block text-xs text-red-300">{{ __($message) }}</span>
                @enderror
            </label>

            <div class="flex flex-wrap gap-3">
                <button
                    class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950 transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                    type="submit"
                >
                    {{ __('Save Changes') }}
                </button>
                <button
                    class="rounded border border-stone-700 bg-stone-950/70 px-4 py-2 text-sm font-semibold text-stone-200 transition hover:border-stone-500 hover:text-white"
                    type="button"
                    wire:click="cancelEditing"
                >
                    {{ __('Cancel') }}
                </button>
            </div>
        </form>
    @endif

    @if ($canReply)
        <form class="space-y-4 rounded border border-stone-700 bg-stone-900/70 p-4" wire:submit="reply">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">{{ __('Add Reply') }}</h2>

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">{{ __('Message') }}</span>
                <textarea
                    class="mt-2 min-h-32 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100 outline-none transition focus:border-amber-300"
                    wire:model="replyBody"
                ></textarea>
                @error('body')
                    <span class="mt-2 block text-xs text-red-300">{{ __($message) }}</span>
                @enderror
                @error('reply')
                    <span class="mt-2 block text-xs text-red-300">{{ __($message) }}</span>
                @enderror
            </label>

            <div class="rounded border border-stone-800 bg-stone-950/70 p-4">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-amber-300">{{ __('Screenshots') }}</h3>

                @if ($allowsAttachments)
                    <input
                        class="mt-4 block w-full text-sm text-stone-200 file:mr-4 file:rounded file:border-0
                            file:cursor-pointer file:bg-amber-400 file:px-4 file:py-2 file:font-semibold file:text-stone-950
                            hover:file:bg-amber-300"
                        type="file"
                        wire:model="attachmentFiles"
                        accept="image/png,image/jpeg,image/webp,image/gif"
                        multiple
                    >
                    <p class="mt-2 text-xs text-stone-500">
                        {{ __('Up to :count image files, :size each.', [
                            'count' => $attachmentMaxFiles,
                            'size' => \App\Support\FileSize::compact($attachmentMaxFileSizeBytes),
                        ]) }}
                    </p>
                    <p class="mt-2 text-xs text-stone-400" wire:loading wire:target="attachmentFiles">
                        {{ __('Uploading screenshots...') }}
                    </p>

                    @if ($attachmentFiles !== [])
                        <div class="mt-4 rounded border border-stone-800 bg-stone-900/60">
                            <ul class="divide-y divide-stone-800">
                                @foreach ($attachmentFiles as $attachmentIndex => $attachmentFile)
                                    <li class="flex items-center justify-between gap-3 px-3 py-2 text-sm text-stone-200">
                                        <div class="min-w-0">
                                            <p class="truncate font-medium">
                                                {{ $attachmentFile->getClientOriginalName() }}
                                            </p>
                                            <p class="text-xs text-stone-500">
                                                {{ number_format(((int) ($attachmentFile->getSize() ?? 0)) / 1024, 1) }} KB
                                            </p>
                                        </div>

                                        <button
                                            class="shrink-0 text-xs font-semibold text-red-300 transition hover:text-red-200"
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
                    <p class="mt-4 text-sm text-stone-400">
                        {{ __('Support attachments are currently disabled.') }}
                    </p>
                @endif

                @error('attachmentFiles')
                    <span class="mt-2 block text-xs text-red-300">{{ __($message) }}</span>
                @enderror

                @error('attachmentFiles.*')
                    <span class="mt-2 block text-xs text-red-300">{{ __($message) }}</span>
                @enderror
            </div>

            <x-human-challenge
                :purpose="\App\Domain\Security\HumanChallengePurpose::SupportTicketReplyAccount"
                livewire
            />

            <button
                class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950 transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                type="submit"
                wire:loading.attr="disabled"
                wire:target="reply,attachmentFiles"
            >
                {{ __('Send Reply') }}
            </button>
        </form>
    @else
        <div class="rounded border border-stone-700 bg-stone-900/70 p-4 text-sm text-stone-300">
            {{ __('You cannot reply to this support ticket anymore because its status is :status.', [
                'status' => $statusLabel,
            ]) }}
        </div>
    @endif
</div>
