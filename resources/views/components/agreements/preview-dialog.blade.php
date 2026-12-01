@props(['agreement', 'titleId', 'showRequirement' => false])

<div class="laac-dialog-overlay" role="dialog" aria-modal="true" aria-labelledby="{{ $titleId }}">
    <div class="laac-dialog laac-dialog--document">
        <div class="laac-dialog-document-header">
            <div>
                <h2 id="{{ $titleId }}" class="laac-dialog-title">
                    {{ $agreement->title }}
                </h2>
                <p class="mt-1 text-xs uppercase tracking-wide text-laac-dim">
                    @if ($showRequirement)
                        {{ __(ucfirst($agreement->requirement)) }} ·
                    @endif
                    {{ __('Version :version', ['version' => $agreement->version]) }}
                </p>
            </div>

            <button type="button" class="laac-dialog-dismiss text-sm font-semibold" wire:click="closeAgreementModal">
                {{ __('Close') }}
            </button>
        </div>

        <div class="theme-scrollbar max-h-[60vh] overflow-y-auto p-4">
            @include(public_theme_view('partials.content.body'), [
                'body' => $agreement->body,
                'bodyFormat' => $agreement->bodyFormat,
                'emptyMessage' => __('Agreement content is empty.'),
            ])
        </div>
    </div>
</div>
