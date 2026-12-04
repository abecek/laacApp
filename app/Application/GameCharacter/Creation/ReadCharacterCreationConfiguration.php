<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Creation;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Naming\CharacterNameConfiguration;
use App\Application\GameDriver\Contracts\GameCharacterCreationDiagnosticsInterface;
use App\Application\GameDriver\Contracts\GameCharacterCreatorInterface;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiter;
use InvalidArgumentException;
use Throwable;

final readonly class ReadCharacterCreationConfiguration
{
    public function __construct(
        private ResolveActiveGameDriver $drivers,
        private AdminPermissionChecker $permissions,
        private RateLimiter $limiter,
        private CharacterNameConfiguration $names,
    ) {}

    /**
     * Read local configuration only; rendering System Status must never depend on a live game database.
     *
     * @return array{enabled: bool, mode: string, templates: int, issues: list<string>, databaseChecked: bool}
     */
    public function read(): array
    {
        return $this->inspect(false);
    }

    /**
     * Explicit SELECT-only probe using the same runtime login as creation, with a ten-second per-admin cooldown.
     *
     * @return array{enabled: bool, mode: string, templates: int, issues: list<string>, databaseChecked: bool}
     *
     * @throws AuthorizationException If an inactive/non-super admin attempts to access the remote probe.
     */
    public function testDatabase(?AdminUser $actor): array
    {
        if ($actor === null || ! $actor->isSuperAdmin()
            || ! $this->permissions->can($actor, AdminPermissionKey::SystemStatusView)) {
            throw new AuthorizationException('Only a super admin may probe character creation configuration.');
        }
        $key = 'admin:'.$actor->getKey().':character-creation-diagnostic';
        if ($this->limiter->tooManyAttempts($key, 1)) {
            $result = $this->read();
            $result['issues'][] = 'Please wait ten seconds before testing the TFS configuration again.';

            return $result;
        }
        $this->limiter->hit($key, 10);

        return $this->inspect(true);
    }

    /**
     * Keep enablement separate from validity, including when operators prepare a disabled feature for activation.
     *
     * @return array{enabled: bool, mode: string, templates: int, issues: list<string>, databaseChecked: bool}
     */
    private function inspect(bool $checkDatabase): array
    {
        $enabled = config('game-character-creation.enabled');
        $result = ['enabled' => $enabled === true, 'mode' => 'unavailable', 'templates' => 0,
            'issues' => [], 'databaseChecked' => false];
        try {
            $this->names->constraints();
        } catch (InvalidArgumentException) {
            $result['issues'][] = 'Character name configuration is invalid. '
                .'Check name_minimum_letters, name_maximum_length and name_forbidden_fragments.';
        }
        if (! is_bool($enabled)) {
            $result['issues'][] = 'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_CREATION_ENABLED '
                .'must be true or false.';
        }
        foreach (['maximum_per_account', 'requests_per_minute'] as $setting) {
            if (filter_var(config('game-character-creation.'.$setting), FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]) === false) {
                $result['issues'][] = 'game-character-creation.'.$setting.' must be a positive integer.';
            }
        }
        try {
            $driver = $this->drivers->resolve();
            if (! $driver instanceof GameCharacterCreatorInterface
                || ! $driver instanceof GameCharacterCreationDiagnosticsInterface) {
                $result['issues'][] = 'The active driver does not support character creation '
                    .'configuration diagnostics.';

                return $result;
            }
            $diagnostic = $driver->characterCreationDiagnostic($checkDatabase);
            $result['mode'] = $diagnostic->mode;
            $result['templates'] = $diagnostic->templateCount;
            $result['issues'] = [...$result['issues'], ...$diagnostic->issues];
            $result['databaseChecked'] = $diagnostic->databaseChecked;
        } catch (Throwable) {
            $result['issues'][] = $checkDatabase
                ? 'TFS validation failed. Check the runtime connection, SELECT grants and starter configuration.'
                : 'Configuration validation failed. Check the active driver and starter configuration.';
        }

        return $result;
    }
}
