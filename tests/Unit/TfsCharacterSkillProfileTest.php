<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameCharacter\Data\HighscoreCategoryData;
use App\Application\GameCharacter\Highscores\PublicHighscoreConfiguration;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameHighscoreRegistry;
use App\Application\GameDriver\ResolveActiveGameDriver;
use InvalidArgumentException;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSkillProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsProfileFactory;
use Laac\TfsGameDriver\TfsColumnSkillProfile;
use Laac\TfsGameDriver\TfsHighscoreCatalog;
use Laac\TfsGameDriver\TfsProfileRegistry;
use Tests\TestCase;

class TfsCharacterSkillProfileTest extends TestCase
{
    public function test_standard_nekiro_mapping_keeps_zero_five_and_exact_large_progress(): void
    {
        $profile = new NekiroTfsCharacterSkillProfile;
        $row = (object) array_fill_keys($profile->readColumns(), '0');
        $row->skill_sword = 5;
        $row->skill_sword_tries = '18446744073709551615';
        $skills = $profile->skills($row);
        $this->assertSame(8, count($skills));
        $this->assertSame(0, $skills[0]->value);
        $sword = array_values(array_filter($skills, fn ($skill) => $skill->key === 'sword'))[0];
        $this->assertSame(5, $sword->value);
        $this->assertSame('18446744073709551615', $sword->progress);
        $this->assertSame(9, count((new TfsHighscoreCatalog)->categories()));
    }

    public function test_missing_source_skill_is_rejected_rather_than_cast_to_zero(): void
    {
        $this->expectException(GameDriverOperationException::class);
        (new TfsColumnSkillProfile(['alchemy' => ['skill_alchemy', null]]))->skills((object) []);
    }

    public function test_custom_profile_registers_its_catalog_and_reuses_nekiro_composition_without_source_io(): void
    {
        $registry = app(TfsProfileRegistry::class);
        $registry->register('custom-ots', fn () => app(NekiroTfsProfileFactory::class)->create(
            'custom-ots', new TfsColumnSkillProfile(['alchemy' => ['skill_alchemy', null]]),
        ), [new HighscoreCategoryData('level', 'Level'), new HighscoreCategoryData('alchemy', 'Alchemy')]);
        config()->set('game-driver.driver', 'tfs');
        config()->set('game-driver.profile', 'custom-ots');
        config()->set('database.connections.game', ['driver' => 'invalid']);
        $categories = app(PublicHighscoreConfiguration::class)->categories();
        $this->assertSame(['level', 'alchemy'], array_column($categories, 'key'));
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertSame('custom-ots', $driver->descriptor()->profile);
        $this->assertNotSame($driver, app(ResolveActiveGameDriver::class)->resolve());
        $fallback = app(GameHighscoreRegistry::class)->categories('tfs', 'unknown-profile');
        $this->assertSame(['level'], array_column($fallback, 'key'));
    }

    public function test_duplicate_profile_registration_is_rejected(): void
    {
        $registry = app(TfsProfileRegistry::class);
        $factory = fn () => app(NekiroTfsProfileFactory::class)->create('custom-ots');
        $registry->register('custom-ots', $factory, [new HighscoreCategoryData('level', 'Level')]);
        $this->expectException(InvalidArgumentException::class);
        $registry->register('custom-ots', $factory, []);
    }
}
