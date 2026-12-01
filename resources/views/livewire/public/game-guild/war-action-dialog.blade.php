<x-forms.confirmation-dialog model="pendingWarAction" :open="$pendingWarAction !== null"
    close-action="closeModal" submit-action="act" :title-id="'war-action-title-'.$this->getId()">
    <x-slot:title>{{ __($pendingWarAction['label'] ?? '') }}</x-slot:title>
    @if ($pendingWarAction !== null)
            <div class="laac-panel laac-panel--inset space-y-3 p-3 text-sm">
                <p class="font-semibold wrap-anywhere text-laac-accent-heading">
                    {{ $pendingWarAction['aggressor'] }} — {{ $pendingWarAction['defender'] }}
                </p>
                <p class="wrap-anywhere text-laac-body">
                    {{ __('Your guild') }}: <strong>{{ $pendingWarAction['guild'] }}</strong><br>
                    {{ __('Leader') }}: {{ $pendingWarAction['leader'] }}
                </p>
            </div>
            <p class="text-sm text-laac-accent-text">{{ __('Confirm this war action?') }}</p>
            @if ($errors->any())
                <ul role="alert" class="space-y-1 laac-feedback laac-state-danger p-3
                    text-sm">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
    @endif
</x-forms.confirmation-dialog>
