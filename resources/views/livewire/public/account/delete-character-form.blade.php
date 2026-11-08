<form wire:submit="submit" novalidate
    class="min-w-0 space-y-5 rounded-lg border border-stone-700 bg-stone-900/90 p-5 sm:p-6">
    <h2 class="break-words text-xl font-semibold text-amber-100">{{ $character->name }}</h2>
    <div class="space-y-3 rounded-lg border border-amber-700 bg-amber-950/30 p-4 text-sm leading-7 text-amber-100">
        @if ($character->deletion_pending && $character->deletionRequest)
            <p>{{ __('Deletion date') }}: {{ $character->deletionRequest->due_at->format('Y-m-d H:i') }} UTC</p>
        @else
            <p>{{ __('Permanent deletion is scheduled after :days days.', ['days' => $delayDays]) }}</p>
        @endif
        <p>{{ __('You cannot cancel this yourself. Contact support by opening a ticket.') }}</p>
        <p>{{ __('The character will be blocked from login and changes while deletion is pending.') }}</p>
    </div>
    @if ($character->deletion_pending)
        <p role="status" class="text-sm text-amber-200">{{ __('Character deletion is already in progress.') }}</p>
    @else
        <label class="block space-y-2 text-sm text-stone-200">
            <span>{{ __('Current password') }}</span>
            <input type="password" wire:model="password" aria-required="true" autocomplete="current-password"
                aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                @if ($errors->has('password')) aria-describedby="deletion-form-errors" @endif
                class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3 py-2
                    focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/20">
        </label>
        @if ($requiresTwoFactor)
            <label class="block space-y-2 text-sm text-stone-200">
                <span>{{ __('Two-factor code') }}</span>
                <input wire:model="code" aria-required="true" inputmode="numeric" autocomplete="one-time-code"
                    aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}"
                    @if ($errors->has('code')) aria-describedby="deletion-form-errors" @endif
                    pattern="[0-9]{6}" minlength="6" maxlength="6"
                    class="min-h-11 w-full rounded border border-stone-600 bg-stone-950 px-3 py-2
                        focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/20">
            </label>
        @endif
        <label class="flex min-h-11 items-start gap-3 text-sm leading-6 text-stone-200">
            <input type="checkbox" wire:model="confirmed" aria-required="true"
                aria-invalid="{{ $errors->has('confirmed') ? 'true' : 'false' }}"
                @if ($errors->has('confirmed')) aria-describedby="deletion-form-errors" @endif
                class="mt-1 size-4 shrink-0 accent-red-400">
            <span>{{ __('I understand that deletion is permanent and I cannot cancel it myself.') }}</span>
        </label>
    @endif
    @if ($errors->any())
        <ul id="deletion-form-errors" role="alert"
            class="space-y-2 rounded border border-red-700 bg-red-950/40 p-4 text-sm text-red-200">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    <div class="flex flex-col-reverse gap-4 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ public_route('account.dashboard') }}"
            class="text-sm font-medium text-amber-300 transition hover:text-amber-200">{{ __('Back') }}</a>
        @unless ($character->deletion_pending)
            <button type="submit" wire:loading.attr="disabled" class="min-h-11 rounded border border-red-400/60
                bg-red-950 px-4 py-2 text-sm font-semibold text-red-100 hover:bg-red-900 disabled:opacity-50">
                {{ __('Schedule deletion') }}
            </button>
        @endunless
    </div>
</form>
