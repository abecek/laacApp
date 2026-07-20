<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components\RichEditor;

use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Contracts\HasSchemas;
use LogicException;

final readonly class RichEditorResolver
{
    /** Resolve the editor targeted by a mounted tool action without assuming a domain-specific form structure. */
    public function resolve(HasSchemas $livewire, array $arguments): RichEditor
    {
        $statePath = $arguments['statePath'] ?? null;

        if (! is_string($statePath) || $statePath === '') {
            throw new LogicException('The rich-text action requires an editor state path.');
        }

        $component = $livewire->getSchema('form')?->getComponent(
            fn (Component $component): bool => $component instanceof RichEditor
                && $component->getStatePath() === "data.{$statePath}",
            withHidden: true,
        );

        if (! $component instanceof RichEditor) {
            throw new LogicException("The [{$statePath}] rich-text editor could not be resolved.");
        }

        return $component;
    }
}
