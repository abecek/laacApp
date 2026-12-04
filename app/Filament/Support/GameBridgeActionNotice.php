<?php

declare(strict_types=1);

namespace App\Filament\Support;

final class GameBridgeActionNotice
{
    /** Explain an unavailable dependency before the administrator confirms the action. */
    public static function description(?string $description = null): ?string
    {
        return filter_var(config('game-bridge.enabled'), FILTER_VALIDATE_BOOL)
            ? $description
            : __('This action requires Game Bridge. Enable it before continuing.');
    }
}
