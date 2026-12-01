<form wire:submit="submit" novalidate class="@container min-w-0 overflow-hidden rounded-xl border border-laac-border
    bg-laac-surface/90 shadow-lg shadow-laac-shadow/20">
    @if ($templates === [])
        <div role="status" class="space-y-4 p-5 sm:p-6">
            <p class="leading-7 text-laac-accent-text">
                {{ __('Character creation is not configured. Please contact support.') }}
            </p>
            <a href="{{ public_route('account.dashboard') }}"
                class="laac-link text-sm font-medium">
                {{ __('Back') }}
            </a>
        </div>
    @else
        <div class="space-y-7 p-5 sm:p-6">
            <div class="space-y-2">
                <label for="character-name" class="flex items-center gap-3 font-semibold text-laac-accent-heading">
                    <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full
                        border border-laac-accent-border/30 bg-laac-accent-surface/40 text-xs text-laac-accent">1</span>
                    {{ __('Character name') }}
                </label>
                <input id="character-name" wire:model="name" aria-required="true"
                    minlength="{{ $nameConstraints['minimum'] }}" maxlength="{{ $nameConstraints['maximum'] }}"
                    pattern="{{ $nameConstraints['pattern'] }}"
                    title="{{ $nameConstraints['message'] }}"
                    x-on:blur="$el.value = $el.value.replace(/^ +| +$/g, ''); $wire.set('name', $el.value, false)"
                    x-on:keydown.enter="$el.value = $el.value.replace(/^ +| +$/g, ''); $wire.set('name', $el.value, false)"
                    autocomplete="off" spellcheck="false"
                    aria-describedby="character-name-help{{ $errors->has('name') ? ' creation-form-errors' : '' }}"
                    aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}"
                    class="laac-field min-h-12 w-full min-w-0 px-4 py-3">
                <p id="character-name-help" class="text-sm leading-6 text-laac-muted">
                    {{ $nameConstraints['message'] }}
                </p>
            </div>

            <fieldset class="min-w-0 space-y-3"
                aria-invalid="{{ $errors->has('sex') ? 'true' : 'false' }}"
                @if ($errors->has('sex')) aria-describedby="creation-form-errors" @endif>
                <legend class="mb-3 flex items-center gap-3 font-semibold text-laac-accent-heading">
                    <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full
                        border border-laac-accent-border/30 bg-laac-accent-surface/40 text-xs text-laac-accent">2</span>
                    {{ __('Sex') }}
                </legend>
                <div class="grid gap-3 @xs:grid-cols-2">
                    @foreach ([0 => __('Female'), 1 => __('Male')] as $value => $label)
                        <label class="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border
                            border-laac-border-strong bg-laac-canvas/50 px-4 py-3 text-sm font-medium text-laac-strong
                            transition hover:border-laac-accent-border/60 has-checked:border-laac-accent-strong/70
                            has-checked:bg-laac-accent-surface/35 has-checked:text-laac-accent-heading
                            focus-within:ring-2 focus-within:ring-laac-accent-strong/50">
                            <input type="radio" name="character-sex" wire:model.live="sex" value="{{ $value }}"
                                aria-required="true"
                                @checked($sex === $value) class="size-4 shrink-0 accent-laac-accent-strong">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div @class([
                'grid min-w-0 gap-4',
                '@xl:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]' => count($templates) > 1,
            ])>
                @if (count($templates) > 1)
                    <fieldset class="min-w-0 space-y-3"
                        @disabled(! $hasSelectedSex)
                        aria-invalid="{{ $errors->has('template') ? 'true' : 'false' }}"
                        aria-describedby="{{ ! $hasSelectedSex ? 'starter-sex-help ' : '' }}{{
                            $errors->has('template') ? 'creation-form-errors' : ''
                        }}">
                        <legend class="mb-3 flex items-center gap-3 font-semibold text-laac-accent-heading">
                            <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full
                                border border-laac-accent-border/30 bg-laac-accent-surface/40 text-xs text-laac-accent">3</span>
                            {{ __('Starting character') }}
                        </legend>
                        @foreach ($templates as $key => $choice)
                            <label wire:key="starter-choice-{{ $key }}" class="flex min-h-12 cursor-pointer
                                items-center gap-3 rounded-lg border border-laac-border-strong bg-laac-canvas/50 px-4 py-3
                                text-sm font-medium text-laac-strong transition hover:border-laac-accent-border/60
                                has-checked:border-laac-accent-strong/70 has-checked:bg-laac-accent-surface/35
                                has-checked:text-laac-accent-heading focus-within:ring-2 focus-within:ring-laac-accent-strong/50
                                has-disabled:cursor-not-allowed has-disabled:opacity-50">
                                <input type="radio" name="character-template" wire:model.live="template"
                                    value="{{ $key }}" @disabled(! $hasSelectedSex)
                                    @checked($hasSelectedSex && $template === $key)
                                    aria-controls="starter-preview" class="size-4 shrink-0 accent-laac-accent-strong">
                                <span class="min-w-0 break-words">{{ __($choice->label) }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endif

                <section id="starter-preview" aria-live="polite" aria-atomic="true"
                    class="min-w-0 space-y-4 rounded-xl border border-laac-accent-border/20 bg-laac-canvas/60 p-5
                        shadow-inner shadow-laac-shadow/20">
                    <p class="text-xs font-semibold uppercase tracking-wider text-laac-muted">
                        {{ __('Your starting character') }}
                    </p>
                    @if ($selectedTemplate)
                        <div wire:key="starter-preview-{{ $template }}-{{ $sex }}" class="space-y-4">
                            <div class="flex min-w-0 items-center gap-4">
                                <div class="grid size-20 shrink-0 place-items-center rounded-lg border
                                    border-laac-accent-border/20 bg-laac-surface/80">
                                    @if ($selectedTemplateImage)
                                        <img src="{{ asset(ltrim($selectedTemplateImage, '/')) }}"
                                            alt="{{ __('Outfit preview for :vocation', [
                                                'vocation' => __($selectedTemplate->label),
                                            ]) }}"
                                            width="64" height="64"
                                            class="size-16 object-contain [image-rendering:pixelated]">
                                    @else
                                        <svg class="size-9 text-laac-accent-strong/70" aria-hidden="true" viewBox="0 0 24 24"
                                            fill="none" stroke="currentColor" stroke-width="1.5"
                                            stroke-linecap="round" stroke-linejoin="round">
                                            <path d="m12 3 7 3v5c0 4.2-2.8 7.6-7 10-4.2-2.4-7-5.8-7-10V6l7-3Z" />
                                            <path d="M12 7v8m-4-4h8" />
                                        </svg>
                                    @endif
                                </div>
                                <h3 class="min-w-0 break-words text-xl font-semibold text-laac-accent-heading">
                                    {{ __($selectedTemplate->label) }}
                                </h3>
                            </div>
                            @if ($selectedTemplate->description)
                                <p class="whitespace-pre-line break-words text-sm leading-7 text-laac-body">{{
                                    __($selectedTemplate->description)
                                }}</p>
                            @endif
                        </div>
                    @elseif (! $hasSelectedSex)
                        <p id="starter-sex-help" class="text-sm leading-7 text-laac-muted">
                            {{ __('Choose a sex before selecting a starting character.') }}
                        </p>
                    @else
                        <p class="text-sm leading-7 text-laac-muted">
                            {{ __('Choose a starting character to see its details.') }}
                        </p>
                    @endif
                </section>
            </div>

            @if ($errors->any())
                <ul id="creation-form-errors" role="alert"
                    class="space-y-2 laac-feedback laac-state-danger p-4 text-sm leading-6">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($statusMessage)
                <p role="status" class="rounded-lg border border-laac-accent-border-muted/60 bg-laac-accent-surface/40
                    p-4 text-sm leading-6 text-laac-accent-text">{{ $statusMessage }}</p>
            @endif
        </div>
        <div class="flex flex-col gap-4 border-t border-laac-border bg-laac-canvas/40 px-5 py-4
            sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <a href="{{ public_route('account.dashboard') }}"
                class="laac-link text-sm font-medium">
                {{ __('Back') }}
            </a>
            <button type="submit" wire:loading.attr="disabled" wire:target="submit"
                @disabled($selectedTemplate === null) class="laac-button">
                <span wire:loading.remove wire:target="submit">{{ __('Create character') }}</span>
                <span wire:loading wire:target="submit">{{ __('Creating character…') }}</span>
            </button>
        </div>
    @endif
</form>
