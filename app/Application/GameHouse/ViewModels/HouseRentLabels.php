<?php

declare(strict_types=1);

namespace App\Application\GameHouse\ViewModels;

final class HouseRentLabels
{
    /** Translate the presentation label for an open rent bill. */
    public static function getStateLabel(string $state): string
    {
        return __(match ($state) {
            'due' => 'Rent due',
            'overdue' => 'Overdue rent',
            'review' => 'Administrator verification required',
            'awaiting_repossession' => 'Awaiting repossession',
            default => 'Unknown rent status',
        });
    }
}
