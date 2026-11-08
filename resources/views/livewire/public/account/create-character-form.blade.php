<form wire:submit="submit" novalidate class="@container min-w-0 overflow-hidden rounded-xl border border-stone-700
    bg-stone-900/90 shadow-lg shadow-black/20">
    @if ($templates === [])
        <div role="status" class="space-y-4 p-5 sm:p-6">
            <p class="leading-7 text-amber-200">
                {{ __('Character creation is not configured. Please contact support.') }}
            </p>
            <a href="{{ public_route('account.dashboard') }}"
                class="text-sm font-medium text-amber-300 transition hover:text-amber-200">
                {{ __('Back') }}
            </a>
        </div>
    @else
        <div class="space-y-7 p-5 sm:p-6">
            <div class="space-y-2">
                <label for="character-name" class="flex items-center gap-3 font-semibold text-amber-100">
                    <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full
                        border border-amber-500/30 bg-amber-950/40 text-xs text-amber-300">1</span>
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
                    class="min-h-12 w-full min-w-0 rounded-lg border border-stone-600 bg-stone-950/80 px-4 py-3
                        text-stone-100 shadow-inner outline-none transition focus:border-amber-400
                        focus:ring-2 focus:ring-amber-400/20">
                <p id="character-name-help" class="text-sm leading-6 text-stone-400">
                    {{ $nameConstraints['message'] }}
                </p>
            </div>

            <fieldset class="min-w-0 space-y-3"
                aria-invalid="{{ $errors->has('sex') ? 'true' : 'false' }}"
                @if ($errors->has('sex')) aria-describedby="creation-form-errors" @endif>
                <legend class="mb-3 flex items-center gap-3 font-semibold text-amber-100">
                    <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full
                        border border-amber-500/30 bg-amber-950/40 text-xs text-amber-300">2</span>
                    {{ __('Sex') }}
                </legend>
                <div class="grid gap-3 @xs:grid-cols-2">
                    @foreach ([0 => __('Female'), 1 => __('Male')] as $value => $label)
                        <label class="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border
                            border-stone-600 bg-stone-950/50 px-4 py-3 text-sm font-medium text-stone-200
                            transition hover:border-amber-500/60 has-checked:border-amber-400/70
                            has-checked:bg-amber-950/35 has-checked:text-amber-100
                            focus-within:ring-2 focus-within:ring-amber-400/50">
                            <input type="radio" name="character-sex" wire:model.live="sex" value="{{ $value }}"
                                aria-required="true"
                                @checked($sex === $value) class="size-4 shrink-0 accent-amber-400">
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
                        <legend class="mb-3 flex items-center gap-3 font-semibold text-amber-100">
                            <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full
                                border border-amber-500/30 bg-amber-950/40 text-xs text-amber-300">3</span>
                            {{ __('Starting character') }}
                        </legend>
                        @foreach ($templates as $key => $choice)
                            <label wire:key="starter-choice-{{ $key }}" class="flex min-h-12 cursor-pointer
                                items-center gap-3 rounded-lg border border-stone-600 bg-stone-950/50 px-4 py-3
                                text-sm font-medium text-stone-200 transition hover:border-amber-500/60
                                has-checked:border-amber-400/70 has-checked:bg-amber-950/35
                                has-checked:text-amber-100 focus-within:ring-2 focus-within:ring-amber-400/50
                                has-disabled:cursor-not-allowed has-disabled:opacity-50">
                                <input type="radio" name="character-template" wire:model.live="template"
                                    value="{{ $key }}" @disabled(! $hasSelectedSex)
                                    @checked($hasSelectedSex && $template === $key)
                                    aria-controls="starter-preview" class="size-4 shrink-0 accent-amber-400">
                                <span class="min-w-0 break-words">{{ __($choice->label) }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endif

                <section id="starter-preview" aria-live="polite" aria-atomic="true"
                    class="min-w-0 space-y-4 rounded-xl border border-amber-500/20 bg-stone-950/60 p-5
                        shadow-inner shadow-black/20">
                    <p class="text-xs font-semibold uppercase tracking-wider text-stone-400">
                        {{ __('Your starting character') }}
                    </p>
                    @if ($selectedTemplate)
                        <div wire:key="starter-preview-{{ $template }}-{{ $sex }}" class="space-y-4">
                            <div class="flex min-w-0 items-center gap-4">
                                <div class="grid size-20 shrink-0 place-items-center rounded-lg border
                                    border-amber-500/20 bg-stone-900/80">
                                    @if ($selectedTemplateImage)
                                        <img src="{{ asset(ltrim($selectedTemplateImage, '/')) }}"
                                            alt="{{ __('Outfit preview for :vocation', [
                                                'vocation' => __($selectedTemplate->label),
                                            ]) }}"
                                            width="64" height="64"
                                            class="size-16 object-contain [image-rendering:pixelated]">
                                    @else
                                        <svg class="size-9 text-amber-400/70" aria-hidden="true" viewBox="0 0 24 24"
                                            fill="none" stroke="currentColor" stroke-width="1.5"
                                            stroke-linecap="round" stroke-linejoin="round">
                                            <path d="m12 3 7 3v5c0 4.2-2.8 7.6-7 10-4.2-2.4-7-5.8-7-10V6l7-3Z" />
                                            <path d="M12 7v8m-4-4h8" />
                                        </svg>
                                    @endif
                                </div>
                                <h3 class="min-w-0 break-words text-xl font-semibold text-amber-100">
                                    {{ __($selectedTemplate->label) }}
                                </h3>
                            </div>
                            @if ($selectedTemplate->description)
                                <p class="whitespace-pre-line break-words text-sm leading-7 text-stone-300">{{
                                    __($selectedTemplate->description)
                                }}</p>
                            @endif
                        </div>
                    @elseif (! $hasSelectedSex)
                        <p id="starter-sex-help" class="text-sm leading-7 text-stone-400">
                            {{ __('Choose a sex before selecting a starting character.') }}
                        </p>
                    @else
                        <p class="text-sm leading-7 text-stone-400">
                            {{ __('Choose a starting character to see its details.') }}
                        </p>
                    @endif
                </section>
            </div>

            @if ($errors->any())
                <ul id="creation-form-errors" role="alert"
                    class="space-y-2 rounded-lg border border-red-700/60 bg-red-950/40
                    p-4 text-sm leading-6 text-red-200">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($statusMessage)
                <p role="status" class="rounded-lg border border-amber-700/60 bg-amber-950/40
                    p-4 text-sm leading-6 text-amber-200">{{ $statusMessage }}</p>
            @endif
        </div>
        <div class="flex flex-col gap-4 border-t border-stone-700 bg-stone-950/40 px-5 py-4
            sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <a href="{{ public_route('account.dashboard') }}"
                class="text-sm font-medium text-amber-300 transition hover:text-amber-200">
                {{ __('Back') }}
            </a>
            <button type="submit" wire:loading.attr="disabled" wire:target="submit"
                @disabled($selectedTemplate === null) class="inline-flex min-h-12 items-center justify-center gap-2
                rounded-lg border border-amber-400/60 bg-amber-950/60 px-6 py-3 font-semibold text-amber-100
                shadow-sm transition hover:border-amber-300 hover:bg-amber-900/60
                focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400
                disabled:cursor-not-allowed disabled:opacity-50">
                <span wire:loading.remove wire:target="submit">{{ __('Create character') }}</span>
                <span wire:loading wire:target="submit">{{ __('Creating character…') }}</span>
            </button>
        </div>
    @endif
</form>
