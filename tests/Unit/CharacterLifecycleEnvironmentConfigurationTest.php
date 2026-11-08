<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Env;
use PHPUnit\Framework\TestCase;

class CharacterLifecycleEnvironmentConfigurationTest extends TestCase
{
    public function test_environment_overrides_operator_settings_and_trims_reserved_fragments(): void
    {
        $configuration = $this->load([
            'GAME_CHARACTER_DELETION_DELAY_DAYS' => '14',
            'GAME_CHARACTER_CREATION_MAXIMUM_PER_ACCOUNT' => '12',
            'GAME_CHARACTER_CREATION_NAME_MINIMUM_LETTERS' => '5',
            'GAME_CHARACTER_CREATION_NAME_MAXIMUM_LENGTH' => '30',
            'GAME_CHARACTER_CREATION_NAME_FORBIDDEN_FRAGMENTS' => 'God, Game Master , Tutor',
        ]);
        $this->assertSame('14', $configuration['deletion']['delay_days']);
        $this->assertSame('12', $configuration['creation']['maximum_per_account']);
        $this->assertSame('5', $configuration['creation']['name_minimum_letters']);
        $this->assertSame('30', $configuration['creation']['name_maximum_length']);
        $this->assertSame(['God', 'Game Master', 'Tutor'], $configuration['creation']['name_forbidden_fragments']);
        $empty = $this->load(['GAME_CHARACTER_CREATION_NAME_FORBIDDEN_FRAGMENTS' => '']);
        $this->assertSame([], $empty['creation']['name_forbidden_fragments']);
    }

    public function test_unset_environment_preserves_existing_defaults(): void
    {
        $configuration = $this->load([
            'GAME_CHARACTER_DELETION_DELAY_DAYS' => null,
            'GAME_CHARACTER_CREATION_MAXIMUM_PER_ACCOUNT' => null,
            'GAME_CHARACTER_CREATION_NAME_MINIMUM_LETTERS' => null,
            'GAME_CHARACTER_CREATION_NAME_MAXIMUM_LENGTH' => null,
            'GAME_CHARACTER_CREATION_NAME_FORBIDDEN_FRAGMENTS' => null,
        ]);
        $this->assertSame(7, $configuration['deletion']['delay_days']);
        $this->assertSame(10, $configuration['creation']['maximum_per_account']);
        $this->assertSame(4, $configuration['creation']['name_minimum_letters']);
        $this->assertSame(29, $configuration['creation']['name_maximum_length']);
        $this->assertSame(['god', 'gamemaster', 'tutor', 'admin'],
            $configuration['creation']['name_forbidden_fragments']);
    }

    /**
     * Reload the real config files without leaking environment changes into other tests or the application.
     *
     * @param  array<string, string|null>  $values
     * @return array{creation: array<string, mixed>, deletion: array<string, mixed>}
     */
    private function load(array $values): array
    {
        $environment = Env::getRepository();
        $originals = [];
        foreach ($values as $key => $value) {
            $originals[$key] = $environment->get($key);
            $value === null ? $environment->clear($key) : $environment->set($key, $value);
        }
        try {
            return [
                'creation' => require dirname(__DIR__, 2).'/config/game-character-creation.php',
                'deletion' => require dirname(__DIR__, 2).'/config/game-character-deletion.php',
            ];
        } finally {
            foreach ($originals as $key => $value) {
                $value === null ? $environment->clear($key) : $environment->set($key, $value);
            }
        }
    }
}
