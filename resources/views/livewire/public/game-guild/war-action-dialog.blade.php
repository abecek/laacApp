<x-forms.confirmation-dialog model="pendingWarAction" :open="$pendingWarAction !== null"
    close-action="closeModal" submit-action="act" :title-id="'war-action-title-'.$this->getId()">
    <x-slot:title>{{ __($pendingWarAction['label'] ?? '') }}</x-slot:title>
    @if ($pendingWarAction !== null)
            <div class="space-y-3 rounded border border-stone-700 bg-stone-950/40 p-3 text-sm">
                <p class="font-semibold wrap-anywhere text-amber-100">
                    {{ $pendingWarAction['aggressor'] }} — {{ $pendingWarAction['defender'] }}
                </p>
                <p class="wrap-anywhere text-stone-300">
                    {{ __('Your guild') }}: <strong>{{ $pendingWarAction['guild'] }}</strong><br>
                    {{ __('Leader') }}: {{ $pendingWarAction['leader'] }}
                </p>
            </div>
            <p class="text-sm text-amber-200">{{ __('Confirm this war action?') }}</p>
            @if ($errors->any())
                <ul role="alert" class="space-y-1 rounded border border-red-700/60 bg-red-950/30 p-3
                    text-sm text-red-200">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
    @endif
</x-forms.confirmation-dialog>
