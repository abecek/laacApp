<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameCharacter\Deletion\CharacterDeletionConfiguration;
use Illuminate\Config\Repository;
use Illuminate\Support\Env;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CharacterLifecycleEnvironmentConfigurationTest extends TestCase
{
    public function test_environment_overrides_operator_settings_and_trims_reserved_fragments(): void
    {
        $reservedFragments = 'God, Game Master , Tutor';
        $configuration = $this->load([
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_DELAY_TIME' => '60m',
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_MAX_CHARACTERS_PER_ACCOUNT' => '12',
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MIN_LETTERS' => '5',
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MAX_LENGTH' => '30',
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_RESERVED_FRAGMENTS' => $reservedFragments,
        ]);
        $this->assertSame(1, $configuration['deletion']['delay_hours']);
        $this->assertSame('12', $configuration['creation']['maximum_per_account']);
        $this->assertSame('5', $configuration['creation']['name_minimum_letters']);
        $this->assertSame('30', $configuration['creation']['name_maximum_length']);
        $this->assertSame(['God', 'Game Master', 'Tutor'], $configuration['creation']['name_forbidden_fragments']);
        $empty = $this->load([
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_RESERVED_FRAGMENTS' => '',
        ]);
        $this->assertSame([], $empty['creation']['name_forbidden_fragments']);
    }

    public function test_unset_environment_preserves_existing_defaults(): void
    {
        $configuration = $this->load([
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_DELAY_TIME' => null,
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_MAX_CHARACTERS_PER_ACCOUNT' => null,
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MIN_LETTERS' => null,
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MAX_LENGTH' => null,
            'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_RESERVED_FRAGMENTS' => null,
        ]);
        $this->assertSame(168, $configuration['deletion']['delay_hours']);
        $this->assertSame(10, $configuration['creation']['maximum_per_account']);
        $this->assertSame(4, $configuration['creation']['name_minimum_letters']);
        $this->assertSame(29, $configuration['creation']['name_maximum_length']);
        $this->assertSame(['god', 'gamemaster', 'tutor', 'admin'],
            $configuration['creation']['name_forbidden_fragments']);
    }

    public function test_deletion_delay_rejects_missing_units_and_invalid_durations(): void
    {
        $key = 'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_DELAY_TIME';
        foreach (['1', '90m', '0h', '8761h'] as $invalid) {
            try {
                $this->load([$key => $invalid]);
                $this->fail('An invalid duration was accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($key, $exception->getMessage());
            }
        }
    }

    public function test_hour_delay_accepts_bounds_and_rejects_invalid_values(): void
    {
        foreach ([1, 168, 8760] as $hours) {
            $settings = new CharacterDeletionConfiguration(new Repository([
                'game-character-deletion' => ['delay_hours' => $hours],
            ]));
            $this->assertSame($hours, $settings->hours());
        }
        foreach ([0, -1, 8761, '1.5', 'invalid', null] as $hours) {
            $settings = new CharacterDeletionConfiguration(new Repository([
                'game-character-deletion' => ['delay_hours' => $hours],
            ]));
            try {
                $settings->hours();
                $this->fail('An invalid hourly delay was accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('delay_hours', $exception->getMessage());
            }
        }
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
