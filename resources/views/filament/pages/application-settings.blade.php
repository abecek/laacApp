<x-filament-panels::page>
    <form x-data="{
        secretDrafts: {},
        rememberSecrets(form) {
            for (const field of form.querySelectorAll('[data-settings-secret]')) {
                const key = field.dataset.settingsSecret
                if (!field.disabled && field.value !== '') {
                    this.secretDrafts[key] = field.value
                } else {
                    delete this.secretDrafts[key]
                }
            }
        },
        settingsKeyTooltip(trigger, theme) {
            return {
                content: trigger.dataset.settingsKeyTooltip,
                theme,
                allowHTML: true,
                interactive: true,
                interactiveBorder: 8,
                onMount({ popper, reference, hide }) {
                    const key = popper.querySelector('[data-settings-key-value]')
                    if (! key) return

                    key.onkeydown = (event) => {
                        if (event.key === 'Escape') {
                            event.stopPropagation()
                            reference.focus({ preventScroll: true })
                            hide()
                        }
                    }
                    key.onblur = (event) => {
                        if (event.relatedTarget !== reference) queueMicrotask(hide)
                    }
                },
                onHide({ popper }) {
                    if (popper.contains(document.activeElement)) return false
                },
            }
        },
        selectSettingsKey(trigger) {
            const tooltip = trigger._tippy
            tooltip?.show()
            const key = tooltip?.popper.querySelector('[data-settings-key-value]')
            if (key) {
                key.focus({ preventScroll: true })
                window.getSelection()?.selectAllChildren(key)
            }
        },
    }"
    x-on:click.capture="
        if ($event.target.closest('.laac-settings-tabs > .fi-tabs [role=tab]')) rememberSecrets($el)
    "
    x-on:submit.prevent="
        rememberSecrets($el)
        const secrets = secretDrafts
        secretDrafts = {}
        for (const field of $el.querySelectorAll('[data-settings-secret]')) {
            field.value = ''
        }
        $wire.save(secrets)
    " class="space-y-6">
        {{ $this->form }}

        @if ($this->canUpdate())
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save">
                {{ __('Save settings') }}
            </x-filament::button>
        @endif
    </form>

    <x-filament::modal id="confirm-application-settings" width="xl">
        <x-slot name="heading">{{ __('Review settings changes') }}</x-slot>

        @php($pending = $this->pending())

        @if ($pending !== null && $pending[0]->changes !== [])
            <ul
                class="theme-scrollbar max-h-[min(24rem,50dvh)] space-y-2 overflow-y-auto overscroll-contain pr-2 text-sm"
                tabindex="0"
                aria-label="{{ __('Settings changes') }}"
            >
                @foreach ($pending[0]->changes as $key => $value)
                    @php($definition = \App\Application\Settings\SettingsDefinitions::all()[$key])
                    <li>
                        <div class="flex flex-wrap items-center gap-2">
                            <strong>{{ __($definition->label) }}</strong>
                            @if ($definition->impact !== null)
                                <x-settings-critical-badge />
                            @endif
                        </div>
                        <span>
                            @if ($value === null)
                                {{ __('Restore inherited value') }}
                            @elseif ($definition->deploymentOnly)
                                {{ __('Save deployment draft') }}
                            @elseif ($definition->isSecret())
                                {{ __('Replace encrypted secret') }}
                            @else
                                {{ __('Set database override') }}
                            @endif
                        </span>
                        @if ($definition->impact !== null)
                            <p>{{ __($definition->impact) }}</p>
                        @endif
                        @if ($definition->deploymentOnly)
                            <p>{{ __('Save a draft here and prepare it from the deployment shell to apply it.') }}</p>
                        @endif
                        @foreach ($pending[0]->notices[$key] ?? [] as $notice)
                            <p class="text-warning-600 dark:text-warning-400">{{ $notice }}</p>
                        @endforeach
                        @if (in_array($key, $pending[0]->warnings, true))
                            <span class="font-semibold text-warning-600 dark:text-warning-400">
                                {{ __('Sensitive setting or deployment override') }}
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @elseif ($pending !== null)
            <p>{{ __('There are no changes to save.') }}</p>
        @endif

        <x-slot name="footerActions">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'confirm-application-settings' })">
                {{ $pending !== null && $pending[0]->changes !== [] ? __('Cancel') : __('Close') }}
            </x-filament::button>
            @if ($pending !== null && $pending[0]->changes !== [])
                <x-filament::button wire:click="confirmSettings" wire:loading.attr="disabled" wire:target="confirmSettings">
                    {{ __('Confirm and save') }}
                </x-filament::button>
            @endif
        </x-slot>
    </x-filament::modal>
</x-filament-panels::page>
