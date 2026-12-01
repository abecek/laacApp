<div class="space-y-5">
    <h1 class="text-2xl font-semibold text-laac-accent-heading">{{ __('Change your character name') }}</h1>
    <p class="text-laac-body">{{ __('Log out of the character in the game before submitting a replacement name.') }}</p>
    @error('name')
        <p role="alert" class="text-laac-danger-marker">{{ $message }}</p>
    @enderror
    @foreach ($strikes as $strike)
        <div class="space-y-3 rounded border border-laac-border p-4">
            <div class="flex items-start justify-between gap-4">
                <h2 class="min-w-0 break-words font-semibold text-laac-heading">
                    <span class="font-normal text-laac-body">{{ __('Player name:') }}</span>
                    {{ $strike->character->name }}
                </h2>
                <time class="shrink-0 text-right text-sm text-laac-muted"
                    datetime="{{ $strike->created_at->toIso8601String() }}">
                    {{ $strike->created_at->copy()->utc()->format('Y-m-d H:i') }} UTC
                </time>
            </div>
            @if (filled($strike->player_reason))
                <p class="break-words text-laac-danger-marker">
                    <strong>{{ __('Reason:') }}</strong>
                    <span class="whitespace-pre-wrap">{{ $strike->player_reason }}</span>
                </p>
            @endif
            @if ($strike->pending_command_id !== null || $strike->source_restricted_at === null)
                <p class="text-laac-body">{{ __('Waiting for game confirmation. Reload this page to check again.') }}</p>
            @else
                <form method="POST" action="{{ public_route('account.characters.rename.store', ['hold' => $strike->id]) }}"
                    class="space-y-3">
                    @csrf
                    <label class="block">
                        <span class="block text-laac-body">{{ __('New character name') }}</span>
                        <input name="name" required
                            minlength="{{ $nameConstraints['minimum'] }}" maxlength="{{ $nameConstraints['maximum'] }}"
                            pattern="{{ $nameConstraints['pattern'] }}" title="{{ $nameConstraints['message'] }}"
                            class="laac-field w-full">
                    </label>
                    <x-forms.primary-button>{{ __('Change name') }}</x-forms.primary-button>
                </form>
            @endif
        </div>
    @endforeach
</div>
