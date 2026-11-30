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
            class="mb-6 rounded border border-emerald-800 bg-emerald-950/30 p-4 text-sm text-emerald-100"
        >
            <p>{{ __($statusMessage) }}</p>

            @if ($ticketReference !== null)
                <p class="mt-2">
                    {{ __('Reference:') }}
                    @if ($ticketUrl !== null)
                        <a class="font-semibold text-amber-300 transition hover:text-amber-200" href="{{ $ticketUrl }}">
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
            class="mb-6 rounded border border-red-800 bg-red-950/40 p-4 text-sm text-red-100"
        >
            {{ __($errorMessage) }}
        </div>
    @endif

    <form class="space-y-6" wire:submit="submit" novalidate>
        <div class="grid gap-5 md:grid-cols-2">
            <label class="block text-sm">
                <span class="font-semibold text-stone-200">{{ __('Category') }}</span>
                <select
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300"
                    wire:model="category"
                >
                    @foreach ($categoryOptions as $value => $label)
                        <option value="{{ $value }}">{{ __($label) }}</option>
                    @endforeach
                </select>
                @error('category')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>

            <label class="block text-sm">
                <span class="font-semibold text-stone-200">{{ __('Contact Email') }}</span>
                <input
                    class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                        outline-none transition focus:border-amber-300 disabled:cursor-not-allowed disabled:opacity-70"
                    type="email"
                    wire:model="contactEmail"
                    autocomplete="email"
                    @disabled($isAuthenticatedUser)
                    @readonly($isAuthenticatedUser)
                >
                <span class="mt-2 block text-xs text-stone-500">
                    @if ($isAuthenticatedUser)
                        {{ __('This email comes from your account and cannot be changed here.') }}
                    @else
                        {{ __('Enter the email address where you would like to receive our reply.') }}
                    @endif
                </span>
                @error('contactEmail')
                    <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <label class="block text-sm">
            <span class="font-semibold text-stone-200">{{ __('Subject') }}</span>
            <input
                class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                type="text"
                wire:model="subject"
                maxlength="255"
            >
            @error('subject')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <label class="block text-sm">
            <span class="font-semibold text-stone-200">{{ __('Message') }}</span>
            <textarea
                class="mt-2 min-h-40 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                    outline-none transition focus:border-amber-300"
                wire:model="messageBody"
            ></textarea>
            @error('messageBody')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror
        </label>

        <div class="rounded border border-stone-700 bg-stone-950/70 p-4 lg:flex lg:items-end lg:gap-6">
            <div class="lg:min-w-0 lg:flex-1">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">
                    {{ __('Optional Game Position') }}
                </h2>
                <p class="mt-2 text-xs text-stone-500">
                    {{ __('X and Y accept values from 0 to 999999. Z accepts values from 0 to 15.') }}
                </p>
            </div>

            <div class="mt-4 grid grid-cols-3 gap-3 lg:mt-0 lg:w-auto lg:flex-none">
                <label class="block w-full text-sm lg:w-24">
                    <span class="font-semibold text-stone-200">X</span>
                    <input
                        class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                            outline-none transition focus:border-amber-300"
                        type="number"
                        min="0"
                        max="999999"
                        step="1"
                        wire:model="gamePositionX"
                    >
                    @error('gamePositionX')
                        <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block w-full text-sm lg:w-24">
                    <span class="font-semibold text-stone-200">Y</span>
                    <input
                        class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                            outline-none transition focus:border-amber-300"
                        type="number"
                        min="0"
                        max="999999"
                        step="1"
                        wire:model="gamePositionY"
                    >
                    @error('gamePositionY')
                        <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block w-full text-sm lg:w-24">
                    <span class="font-semibold text-stone-200">Z</span>
                    <input
                        class="mt-2 w-full rounded border border-stone-700 bg-stone-950 px-3 py-2 text-stone-100
                            outline-none transition focus:border-amber-300"
                        type="number"
                        min="0"
                        max="15"
                        step="1"
                        wire:model="gamePositionZ"
                    >
                    @error('gamePositionZ')
                        <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
                    @enderror
                </label>
            </div>
        </div>

        <div class="rounded border border-stone-700 bg-stone-950/70 p-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-amber-300">{{ __('Screenshots') }}</h2>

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
                    {{ __('Sign in to attach screenshots to your support ticket.') }}
                </p>
            @endif

            @error('attachmentFiles')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
            @enderror

            @error('attachmentFiles.*')
                <span class="mt-2 block text-xs text-red-300">{{ $message }}</span>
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
                @include('themes.main.partials.content.back-link', [
                    'url' => public_route('account.support.index'),
                    'wrapperClass' => 'm-0',
                ])
            @endif
            <div @class(['flex flex-wrap items-center gap-3', 'ml-auto' => $isAuthenticatedUser])>
                <button
                    class="rounded border border-amber-400 bg-amber-400 px-4 py-2 text-sm font-semibold text-stone-950
                        transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="submit,attachmentFiles"
                >
                    {{ __('Create Ticket') }}
                </button>

                <span class="text-sm text-stone-400" wire:loading wire:target="submit">
                    {{ __('Creating support ticket...') }}
                </span>
            </div>
        </div>
    </form>
</div>
