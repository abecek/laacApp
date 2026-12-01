<form wire:submit="submit" novalidate
    class="laac-panel min-w-0 space-y-5 p-5 sm:p-6">
    <h2 class="break-words text-xl font-semibold text-laac-accent-heading">{{ $character->name }}</h2>
    <div class="space-y-3 rounded-lg border border-laac-accent-border-muted bg-laac-accent-surface/30 p-4 text-sm leading-7 text-laac-accent-heading">
        @if ($character->deletion_pending && $character->deletionRequest)
            <p>{{ __('Deletion date') }}: {{ $character->deletionRequest->due_at->format('Y-m-d H:i') }} UTC</p>
        @else
            <p>{{ __('Permanent deletion is scheduled after :hours h.', ['hours' => $delayHours]) }}</p>
        @endif
        <p>{{ __('You cannot cancel this yourself. Contact support by opening a ticket.') }}</p>
        <p>{{ __('The character will be blocked from login and changes while deletion is pending.') }}</p>
    </div>
    @if ($character->deletion_pending)
        <p role="status" class="text-sm text-laac-accent-text">{{ __('Character deletion is already in progress.') }}</p>
    @else
        <label class="block space-y-2 text-sm text-laac-strong">
            <span>{{ __('Current password') }}</span>
            <input type="password" wire:model="password" aria-required="true" autocomplete="current-password"
                aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                @if ($errors->has('password')) aria-describedby="deletion-form-errors" @endif
                class="laac-field w-full">
        </label>
        @if ($requiresTwoFactor)
            <label class="block space-y-2 text-sm text-laac-strong">
                <span>{{ __('Two-factor code') }}</span>
                <input wire:model="code" aria-required="true" inputmode="numeric" autocomplete="one-time-code"
                    aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}"
                    @if ($errors->has('code')) aria-describedby="deletion-form-errors" @endif
                    pattern="[0-9]{6}" minlength="6" maxlength="6"
                    class="laac-field w-full">
            </label>
        @endif
        <label class="flex min-h-11 items-start gap-3 text-sm leading-6 text-laac-strong">
            <input type="checkbox" wire:model="confirmed" aria-required="true"
                aria-invalid="{{ $errors->has('confirmed') ? 'true' : 'false' }}"
                @if ($errors->has('confirmed')) aria-describedby="deletion-form-errors" @endif
                class="mt-1 size-4 shrink-0 accent-laac-destructive-fill">
            <span>{{ __('I understand that deletion is permanent and I cannot cancel it myself.') }}</span>
        </label>
    @endif
    @if ($errors->any())
        <ul id="deletion-form-errors" role="alert"
            class="space-y-2 laac-feedback laac-state-danger p-4 text-sm">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    <div class="flex flex-col-reverse gap-4 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ public_route('account.dashboard') }}"
            class="laac-link text-sm font-medium">{{ __('Back') }}</a>
        @unless ($character->deletion_pending)
            <button type="submit" wire:loading.attr="disabled" class="min-h-11 rounded border border-laac-destructive-fill/60
                bg-laac-destructive-surface px-4 py-2 text-sm font-semibold text-laac-destructive-heading
                hover:bg-laac-destructive-surface disabled:opacity-50">
                {{ __('Schedule deletion') }}
            </button>
        @endunless
    </div>
</form>
