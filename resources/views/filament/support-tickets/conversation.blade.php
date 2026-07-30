@php
    /** @var \App\Models\Support\SupportTicket $record */
    /** @var \App\Filament\Resources\SupportTickets\Pages\ViewSupportTicket $livewire */
    $editableAdminMessageId = $livewire->editableAdminMessageId();
    $adminAuthorType = \App\Domain\Support\SupportMessageAuthorType::AdminUser->value;
    $publicAuthorType = \App\Domain\Support\SupportMessageAuthorType::PublicUser->value;
    $guestAuthorType = \App\Domain\Support\SupportMessageAuthorType::Guest->value;
    $externalSecurityReporterAuthorType = \App\Domain\Support\SupportMessageAuthorType::ExternalSecurityReporter->value;
    $systemAuthorType = \App\Domain\Support\SupportMessageAuthorType::System->value;
@endphp

<style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    .laac-support-conversation {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .laac-support-message {
        border: 1px solid var(--gray-700);
        border-radius: 0.75rem;
        padding: 1rem;
    }

    .laac-support-message-admin {
        background: color-mix(in srgb, var(--warning-950, #451a03) 35%, transparent);
        border-color: color-mix(in srgb, var(--warning-700, #a16207) 45%, var(--gray-700));
    }

    .laac-support-message-public {
        background: color-mix(in srgb, var(--gray-900) 60%, transparent);
    }

    .laac-support-message-note {
        background: color-mix(in srgb, var(--info-950, #082f49) 35%, transparent);
        border-color: color-mix(in srgb, var(--info-700, #0369a1) 45%, var(--gray-700));
    }

    .laac-support-message-header {
        align-items: flex-start;
        display: flex;
        gap: 0.75rem;
        justify-content: space-between;
    }

    .laac-support-message-author {
        align-items: center;
        color: var(--gray-100);
        display: flex;
        flex-wrap: wrap;
        font-size: 0.875rem;
        font-weight: 600;
        gap: 0.5rem;
        line-height: 1.25rem;
    }

    .laac-support-message-author-danger {
        color: var(--danger-300);
    }

    .laac-support-message-meta {
        align-items: center;
        color: var(--gray-400);
        display: flex;
        flex-wrap: wrap;
        font-size: 0.75rem;
        gap: 0.5rem;
        justify-content: flex-end;
        line-height: 1rem;
        text-align: right;
    }

    .laac-support-badge {
        border: 1px solid var(--gray-600);
        border-radius: 0.375rem;
        color: var(--gray-200);
        display: inline-flex;
        font-size: 0.625rem;
        font-weight: 700;
        line-height: 1rem;
        padding: 0.0625rem 0.375rem;
        text-transform: uppercase;
    }

    .laac-support-badge-success {
        border-color: var(--success-700);
        color: var(--success-300);
    }

    .laac-support-badge-danger {
        border-color: var(--danger-700);
        color: var(--danger-300);
    }

    .laac-support-badge-warning {
        border-color: var(--warning-700, #a16207);
        color: var(--warning-300, #fcd34d);
    }

    .laac-support-badge-info {
        border-color: var(--info-700, #0369a1);
        color: var(--info-300, #7dd3fc);
    }

    .laac-support-message-body {
        color: var(--gray-300);
        font-size: 0.875rem;
        line-height: 1.5rem;
        margin-top: 0.75rem;
        white-space: pre-line;
    }

    .laac-support-actions,
    .laac-support-footer-actions,
    .laac-support-edit-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-top: 1rem;
    }

    .laac-support-footer-actions {
        border-top: 1px solid var(--gray-800);
        margin-top: 0.25rem;
        padding-top: 1rem;
    }

    .laac-support-button {
        border: 1px solid var(--gray-700);
        border-radius: 0.5rem;
        color: var(--gray-200);
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1rem;
        padding: 0.375rem 0.75rem;
        transition: border-color 150ms ease, color 150ms ease;
    }

    .laac-support-button:hover {
        border-color: var(--primary-400);
        color: var(--primary-300);
    }

    .laac-support-button-primary {
        background: var(--primary-500);
        border-color: var(--primary-500);
        color: white;
    }

    .laac-support-button-primary:hover {
        background: var(--primary-400);
        border-color: var(--primary-400);
        color: white;
    }

    .laac-support-edit-form {
        margin-top: 1rem;
    }

    .laac-support-edit-label {
        color: var(--gray-200);
        display: block;
        font-size: 0.875rem;
        font-weight: 600;
    }

    .laac-support-edit-textarea {
        background: color-mix(in srgb, var(--gray-950) 80%, black);
        border: 1px solid var(--gray-700);
        border-radius: 0.5rem;
        color: var(--gray-100);
        margin-top: 0.5rem;
        min-height: 8rem;
        outline: none;
        padding: 0.625rem 0.75rem;
        width: 100%;
    }

    .laac-support-edit-textarea:focus {
        border-color: var(--primary-400);
    }

    .laac-support-error {
        color: var(--danger-300);
        display: block;
        font-size: 0.75rem;
        margin-top: 0.5rem;
    }

    .laac-support-attachments {
        display: grid;
        gap: 1rem;
        margin-top: 1rem;
    }

    .laac-support-attachment {
        border: 1px solid var(--gray-700);
        border-radius: 0.75rem;
        padding: 0.75rem;
    }

    .laac-support-attachment-image {
        background: var(--gray-950);
        border: 1px solid var(--gray-700);
        border-radius: 0.5rem;
        max-height: 14rem;
    }

    .laac-support-attachment-meta {
        color: var(--gray-200);
        font-size: 0.875rem;
        margin-top: 0.75rem;
    }

    .laac-support-attachment-submeta {
        color: var(--gray-400);
        font-size: 0.75rem;
        margin-top: 0.125rem;
    }

    .laac-support-link {
        color: var(--primary-300);
        display: inline-block;
        font-size: 0.875rem;
        margin-top: 0.5rem;
        text-decoration: underline;
    }

    @media (max-width: 640px) {
        .laac-support-message-header {
            flex-direction: column;
        }

        .laac-support-message-meta {
            justify-content: flex-start;
            text-align: left;
        }
    }
</style>

@if ($record->messages->isEmpty())
    <div class="laac-support-message-body">No messages yet.</div>
@else
    <div class="laac-support-conversation">
        @foreach ($record->messages as $message)
            @php
                $authorType = $message->getRawOriginal('author_type');
                $messageClass = match (true) {
                    $message->is_internal_note => 'laac-support-message-note',
                    $authorType === $adminAuthorType => 'laac-support-message-admin',
                    default => 'laac-support-message-public',
                };
                $authorLabel = match ($authorType) {
                    $adminAuthorType => $message->authorAdminUser->nickname ?? 'Admin',
                    $publicAuthorType => $message->authorPublicUser->nickname ?? 'Public user',
                    $guestAuthorType => 'Guest',
                    $externalSecurityReporterAuthorType => 'External security reporter',
                    $systemAuthorType => 'System',
                    default => 'Unknown',
                };
                $authorLabelClass = $authorType === $externalSecurityReporterAuthorType
                    ? 'laac-support-message-author-danger'
                    : '';
                $isEditingThisMessage = $livewire->editReplyMsgId === $message->getKey();
                $emailBadgeClass = null;
                $emailBadgeLabel = null;

                if (! $message->is_internal_note && $authorType === $adminAuthorType) {
                    $emailBadgeClass = match ($message->email_delivery_status) {
                        \App\Domain\Support\SupportTicketEmailDeliveryStatus::Sent => 'laac-support-badge-success',
                        \App\Domain\Support\SupportTicketEmailDeliveryStatus::SendingFailed
                            => 'laac-support-badge-danger',
                        \App\Domain\Support\SupportTicketEmailDeliveryStatus::EmailSkipped
                            => 'laac-support-badge-warning',
                        \App\Domain\Support\SupportTicketEmailDeliveryStatus::NotSent => '',
                        default => null,
                    };
                    $emailBadgeLabel = match ($message->email_delivery_status) {
                        \App\Domain\Support\SupportTicketEmailDeliveryStatus::Sent => 'Email Sent',
                        \App\Domain\Support\SupportTicketEmailDeliveryStatus::SendingFailed => 'Email Sending Failed',
                        \App\Domain\Support\SupportTicketEmailDeliveryStatus::EmailSkipped => 'Email Skipped',
                        \App\Domain\Support\SupportTicketEmailDeliveryStatus::NotSent => 'Email Not Sent',
                        default => null,
                    };
                }
            @endphp

            <article class="laac-support-message {{ $messageClass }}">
                <div class="laac-support-message-header">
                    <div class="laac-support-message-author">
                        <span class="{{ $authorLabelClass }}">{{ $authorLabel }}</span>

                        @if ($message->is_internal_note)
                            <span class="laac-support-badge laac-support-badge-info">Internal note</span>
                        @endif
                    </div>

                    <div class="laac-support-message-meta">
                        @if ($emailBadgeClass !== null && $emailBadgeLabel !== null)
                            <span class="laac-support-badge {{ $emailBadgeClass }}">{{ $emailBadgeLabel }}</span>
                        @endif

                        <span>{{ $message->created_at?->format('Y-m-d H:i:s') ?? 'Unknown time' }}</span>

                        @if ($message->edited_at !== null)
                            <span>edited</span>
                        @endif
                    </div>
                </div>

                <div class="laac-support-message-body">{{ $message->body }}</div>

                @if ($editableAdminMessageId === $message->getKey() && ! $isEditingThisMessage)
                    <div class="laac-support-actions">
                        <button
                            class="laac-support-button"
                            type="button"
                            wire:click="startEditingAdminReply({{ $message->getKey() }})"
                        >
                            Edit my last reply
                        </button>
                    </div>
                @endif

                @if ($isEditingThisMessage)
                    <form class="laac-support-edit-form" wire:submit="saveEditingAdminReply">
                        <label class="laac-support-edit-label">
                            Reply
                            <textarea
                                class="laac-support-edit-textarea"
                                wire:model="editReplyBody"
                            ></textarea>
                        </label>

                        @error('body')
                            <span class="laac-support-error">{{ $message }}</span>
                        @enderror

                        @error('editReplyBody')
                            <span class="laac-support-error">{{ $message }}</span>
                        @enderror

                        <div class="laac-support-edit-actions">
                            <button class="laac-support-button laac-support-button-primary" type="submit">
                                Save Changes
                            </button>
                            <button
                                class="laac-support-button"
                                type="button"
                                wire:click="cancelEditingAdminReply"
                            >
                                Cancel
                            </button>
                        </div>
                    </form>
                @endif

                @if ($message->attachments->isNotEmpty())
                    <div class="laac-support-attachments">
                        @foreach ($message->attachments as $attachment)
                            @php
                                $previewUrl = route('admin.support-attachments.preview', [
                                    'attachment' => $attachment->getKey(),
                                ]);
                            @endphp

                            <div class="laac-support-attachment">
                                @if ($attachment->wasRemovedByRetention())
                                    <div class="laac-support-attachment-meta">
                                        <div>{{ $attachment->original_name }}</div>
                                        <div class="laac-support-attachment-submeta">
                                            Attachment existed, but was removed from hot storage by
                                            {{ $attachment->retention_mode ?? 'retention' }} retention.
                                        </div>
                                    </div>
                                @else
                                    <a href="{{ $previewUrl }}" target="_blank" rel="noopener noreferrer">
                                        <img
                                            src="{{ $previewUrl }}"
                                            alt="{{ $attachment->original_name }}"
                                            class="laac-support-attachment-image"
                                            loading="lazy"
                                        >
                                    </a>
                                    <div class="laac-support-attachment-meta">
                                        <div>{{ $attachment->original_name }}</div>
                                        <div class="laac-support-attachment-submeta">
                                            {{ $attachment->mime_type ?: 'unknown' }}
                                            • {{ number_format($attachment->size_bytes) }} bytes
                                        </div>
                                        <a
                                            href="{{ $previewUrl }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="laac-support-link"
                                        >
                                            Open preview
                                        </a>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </article>
        @endforeach

        @if (
            \App\Filament\Resources\SupportTickets\SupportTicketResource::canReply() ||
            \App\Filament\Resources\SupportTickets\SupportTicketResource::canCreateNotes()
        )
            <div class="laac-support-footer-actions">
                @if (\App\Filament\Resources\SupportTickets\SupportTicketResource::canReply())
                    <button
                        class="laac-support-button laac-support-button-primary"
                        type="button"
                        wire:click="mountAction('reply')"
                    >
                        Reply
                    </button>
                @endif

                @if (\App\Filament\Resources\SupportTickets\SupportTicketResource::canCreateNotes())
                    <button
                        class="laac-support-button laac-support-button-primary"
                        type="button"
                        wire:click="mountAction('addNote')"
                    >
                        Add Internal Note
                    </button>
                @endif
            </div>
        @endif
    </div>
@endif
