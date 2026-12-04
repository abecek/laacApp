<?php

declare(strict_types=1);

namespace App\Filament\Pages\Sections;

use App\Application\GameCharacter\Creation\ReadCharacterCreationConfiguration;
use App\Filament\Pages\SystemStatus;
use Filament\Actions\Action;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class CharacterCreationStatusSection
{
    public function __construct(private ReadCharacterCreationConfiguration $configuration) {}

    /** Present profile-independent diagnostic results without connecting to the game database on page render. */
    public function make(SystemStatus $page, bool $canProbe): Section
    {
        $status = $page->creationDiagnostic ?? $this->configuration->read();
        $valid = $status['issues'] === [];

        return Section::make('Character creation')
            ->key('characterCreation')
            ->headerActions([
                Action::make('validateCharacterCreation')
                    ->label('Validate TFS configuration')
                    ->visible($canProbe)
                    ->action(fn () => $page->validateCharacterCreation()),
            ])
            ->schema([
                Text::make('Character creation: '.($status['enabled'] ? 'enabled' : 'disabled'))
                    ->badge()->color($status['enabled'] ? 'success' : 'warning'),
                Text::make('Configuration: '.($valid ? 'checks passed' : 'requires attention'))
                    ->badge()->color($valid ? 'success' : 'danger'),
                Text::make('Template source: '.$status['mode'].'; starters: '.$status['templates'].'.'),
                ...array_map(static fn (string $issue): Text => Text::make($issue)->color('danger'), $status['issues']),
                Text::make($status['databaseChecked']
                    ? 'TFS read-only checks completed using the runtime connection.'
                    : 'TFS not tested. A super admin can validate source tables, samples and starting towns.'),
                Text::make('No characters are created. Map tiles, engine item definitions, transaction support and '
                    .'INSERT grants still require operator verification. Changes require a fresh check.'),
            ]);
    }
}
