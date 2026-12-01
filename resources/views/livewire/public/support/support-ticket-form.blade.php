@php
    /** @var bool $allowsAttachments */
    /** @var int $attachmentMaxFiles */
    /** @var int $attachmentMaxFileSizeBytes */
    /** @var array<string, string> $categoryOptions */
    /** @var bool $isAuthenticatedUser */
@endphp

<div
    x-data
    x-on:support-ticket-feedback.window="$nextTick(() => { const target = $refs.supportFeedbackAnchor; if (target) { const top = target.getBoundingClientRect().top + window.scrollY - 96; window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' }); } })"
>
    <div x-ref="supportFeedbackAnchor"></div>

    @if ($statusMessage !== null)
        <div
            class="mb-6 laac-feedback laac-state-success p-4 text-sm"
        >
            <p>{{ __($statusMessage) }}</p>

            @if ($ticketReference !== null)
                <p class="mt-2">
                    {{ __('Reference:') }}
                    @if ($ticketUrl !== null)
                        <a class="laac-link font-semibold" href="{{ $ticketUrl }}">
                            {{ $ticketReference }}
                        </a>
                    @else
                        <span class="font-semibold">{{ $ticketReference }}</span><br>
                        {{ __('Please save this reference number. You may need it when contacting Support about this request.') }}
                    @endif
                </p>
            @endif
        </div>
    @endif

    @if ($errorMessage !== null)
        <div
            class="mb-6 laac-feedback laac-state-danger p-4 text-sm"
        >
            {{ __($errorMessage) }}
        </div>
    @endif

    <form class="space-y-6" wire:submit="submit" novalidate>
        <div class="grid gap-5 md:grid-cols-2">
            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Category') }}</span>
                <select
                    class="laac-field mt-2 w-full"
                    wire:model="category"
                >
                    @foreach ($categoryOptions as $value => $label)
                        <option value="{{ $value }}">{{ __($label) }}</option>
                    @endforeach
                </select>
                @error('category')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="laac-field-label">{{ __('Contact Email') }}</span>
                <input
                    class="laac-field mt-2 w-full disabled:cursor-not-allowed disabled:opacity-70"
                    type="email"
                    wire:model="contactEmail"
                    autocomplete="email"
                    @disabled($isAuthenticatedUser)
                    @readonly($isAuthenticatedUser)
                >
                <span class="mt-2 block text-xs text-laac-dim">
                    @if ($isAuthenticatedUser)
                        {{ __('This email comes from your account and cannot be changed here.') }}
                    @else
                        {{ __('Enter the email address where you would like to receive our reply.') }}
                    @endif
                </span>
                @error('contactEmail')
                    <span class="laac-field-error mt-2">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Subject') }}</span>
            <input
                class="laac-field mt-2 w-full"
                type="text"
                wire:model="subject"
                maxlength="255"
            >
            @error('subject')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <label class="block text-sm">
            <span class="laac-field-label">{{ __('Message') }}</span>
            <textarea
                class="laac-field mt-2 min-h-40 w-full"
                wire:model="messageBody"
            ></textarea>
            @error('messageBody')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </label>

        <div class="laac-panel laac-panel--inset lg:flex lg:items-end lg:gap-6">
            <div class="lg:min-w-0 lg:flex-1">
                <h2 class="laac-section-label">
                    {{ __('Optional Game Position') }}
                </h2>
                <p class="mt-2 text-xs text-laac-dim">
                    {{ __('X and Y accept values from 0 to 999999. Z accepts values from 0 to 15.') }}
                </p>
            </div>

            <div class="mt-4 grid grid-cols-3 gap-3 lg:mt-0 lg:w-auto lg:flex-none">
                <label class="block w-full text-sm lg:w-24">
                    <span class="laac-field-label">X</span>
                    <input
                        class="laac-field mt-2 w-full"
                        type="number"
                        min="0"
                        max="999999"
                        step="1"
                        wire:model="gamePositionX"
                    >
                    @error('gamePositionX')
                        <span class="laac-field-error mt-2">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block w-full text-sm lg:w-24">
                    <span class="laac-field-label">Y</span>
                    <input
                        class="laac-field mt-2 w-full"
                        type="number"
                        min="0"
                        max="999999"
                        step="1"
                        wire:model="gamePositionY"
                    >
                    @error('gamePositionY')
                        <span class="laac-field-error mt-2">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block w-full text-sm lg:w-24">
                    <span class="laac-field-label">Z</span>
                    <input
                        class="laac-field mt-2 w-full"
                        type="number"
                        min="0"
                        max="15"
                        step="1"
                        wire:model="gamePositionZ"
                    >
                    @error('gamePositionZ')
                        <span class="laac-field-error mt-2">{{ $message }}</span>
                    @enderror
                </label>
            </div>
        </div>

        <div class="laac-panel laac-panel--inset">
            <h2 class="laac-section-label">{{ __('Screenshots') }}</h2>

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
                    {{ __('Sign in to attach screenshots to your support ticket.') }}
                </p>
            @endif

            @error('attachmentFiles')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror

            @error('attachmentFiles.*')
                <span class="laac-field-error mt-2">{{ $message }}</span>
            @enderror
        </div>

        <x-human-challenge
            :purpose="$isAuthenticatedUser
                ? \App\Domain\Security\HumanChallengePurpose::SupportTicketCreateAccount
                : \App\Domain\Security\HumanChallengePurpose::SupportTicketCreateGuest"
            livewire
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            @if ($isAuthenticatedUser)
                @include(public_theme_view('partials.content.back-link'), [
                    'url' => public_route('account.support.index'),
                    'wrapperClass' => 'm-0',
                ])
            @endif
            <div @class(['flex flex-wrap items-center gap-3', 'ml-auto' => $isAuthenticatedUser])>
                <button
                    class="laac-button"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="submit,attachmentFiles"
                >
                    {{ __('Create Ticket') }}
                </button>

                <span class="text-sm text-laac-muted" wire:loading wire:target="submit">
                    {{ __('Creating support ticket...') }}
                </span>
            </div>
        </div>
    </form>
</div>
