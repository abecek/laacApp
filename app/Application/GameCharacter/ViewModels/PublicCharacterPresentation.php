<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\ViewModels;

use Carbon\CarbonInterface;

final readonly class PublicCharacterPresentation
{
    /** Translate canonical keys while accepting pre-normalization read-model values during rollout. */
    public function sexLabel(string $sexKey): string
    {
        return match ($sexKey) {
            '0', 'female' => __('Female'),
            '1', 'male' => __('Male'),
            default => __('Unknown'),
        };
    }

    /** Label the standard no-vocation name without changing synchronized IDs or custom vocation names. */
    public function vocationLabel(?string $vocationName): string
    {
        return match ($vocationName) {
            'None', 'No Vocation' => __('No Vocation'),
            null => __('Unknown'),
            default => $vocationName,
        };
    }

    /** A missing TFS timestamp means the character has never logged in. */
    public function lastLoginLabel(?CarbonInterface $lastLoginAt): string
    {
        return $lastLoginAt?->format('Y-m-d H:i') ?? __('Never');
    }

    /** Group a potentially unsigned 64-bit experience value without converting it to an int or float. */
    public function experienceLabel(string $experience, string $locale): string
    {
        $separator = match ($locale) {
            'pl' => "\u{202F}",
            'br' => '.',
            default => ',',
        };

        return preg_replace('/\B(?=(?:[0-9]{3})+$)/', $separator, $experience) ?? $experience;
    }
}
