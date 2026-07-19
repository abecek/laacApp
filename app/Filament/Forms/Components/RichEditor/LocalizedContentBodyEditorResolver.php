<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components\RichEditor;

use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Contracts\HasSchemas;
use LogicException;

final readonly class LocalizedContentBodyEditorResolver
{
    /**
     * @param  array<string, mixed>  $arguments
     *
     * @throws LogicException
     */
    public function resolve(HasSchemas $livewire, array $arguments): RichEditor
    {
        $locale = $arguments['locale'] ?? null;

        if (! is_string($locale) || $locale === '') {
            throw new LogicException('The localized content body action requires a locale.');
        }

        $component = $livewire->getSchema('form')?->getComponent(
            fn (Component $component): bool => $component instanceof RichEditor
                && $component->getStatePath() === "data.translations.{$locale}.body",
            withHidden: true,
        );

        if (! $component instanceof RichEditor) {
            throw new LogicException("The {$locale} content body editor could not be resolved.");
        }

        return $component;
    }
}
