@php
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Widgets\View\Components\ChartWidgetComponent;
    use Illuminate\View\ComponentAttributeBag;
@endphp

<x-filament-widgets::widget class="fi-wi-chart">
    <x-filament::section :heading="$this->getHeading()">
        <x-slot name="afterHeader">
            <x-filament::icon-button
                icon="heroicon-o-information-circle"
                :label="'About: ' . $this->getHeading()"
                :tooltip="$this->getChartHelp()"
                color="gray"
                size="sm"
                x-on:click="$el._tippy?.show()"
                x-on:keydown.escape="$el._tippy?.hide()"
            />
        </x-slot>

        {{-- Retain Filament's chart adapter, theme color probes and sizing; only the header layout is customized. --}}
        <div
            style="height: {{ $this->getMaxHeight() }}"
            x-load
            x-load-src="{{ FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
            wire:ignore
            data-chart-type="{{ $this->getType() }}"
            x-data="chart({
                cachedData: @js($this->getCachedData()),
                options: @js($this->getOptions()),
                type: @js($this->getType()),
            })"
            {{ (new ComponentAttributeBag)
                ->color(ChartWidgetComponent::class, $this->getColor())
                ->class(['fi-wi-chart-canvas-ctn', 'fi-wi-chart-canvas-ctn-no-aspect-ratio']) }}
        >
            <canvas
                x-ref="canvas"
                style="width: 100%; height: 100%; max-height: 100%"
            ></canvas>
            <span x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
            <span x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
            <span x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
            <span x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
