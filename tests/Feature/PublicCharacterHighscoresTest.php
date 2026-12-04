<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Highscores\ListPublicCharacterHighscores;
use App\Application\GameCharacter\ListPublicVocationGroups;
use App\Livewire\Public\GameCharacter\CharacterHighscores;
use App\Models\GameDriver\GameCharacter;
use Database\Seeders\SeoPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublicCharacterHighscoresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('game-worlds.default', 'primary');
        config()->set('game-worlds.worlds', [
            'primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true],
            'secondary' => ['name' => 'Secondary', 'server_key' => 'secondary', 'public' => true],
        ]);
    }

    public function test_level_ranking_is_deterministic_and_uses_the_public_eligibility_boundary(): void
    {
        $this->character('1', 'Zulu', 100, '1000');
        $this->character('2', 'Alpha', 100, '2000');
        $this->character('3', 'Beta', 100, '2000');
        $this->character('4', 'Lower', 99, '999999');
        $this->character('5', 'Hidden', 999, '1', visible: false);
        $this->character('6', 'Privileged', 999, '1', privileged: true);
        $this->character('7', 'Missing', 999, '1', missing: true);
        $this->character('8', 'Other World', 999, '1', serverKey: 'secondary');

        $ranking = app(ListPublicCharacterHighscores::class)->list('primary', null, 25, 1);

        $this->assertSame(['Alpha', 'Beta', 'Zulu', 'Lower'], $ranking->pluck('name')->all());
        $this->assertSame([1, 2, 3, 4], $ranking->pluck('position')->all());
        $this->assertSame([100, 100, 100, 99], $ranking->pluck('level')->all());
        $this->assertSame(['Knight', 'Knight', 'Knight', 'Knight'], $ranking->pluck('vocationName')->all());
    }

    public function test_vocation_groups_include_promotions_monk_and_the_zero_none_group(): void
    {
        $this->character(
            '1',
            'Rooker',
            8,
            '100',
            vocationKey: '0',
            vocationName: 'None',
            groupKey: '0',
            groupName: 'None',
        );
        $this->character(
            '2',
            'Elite',
            80,
            '100',
            vocationKey: '8',
            vocationName: 'Elite Knight',
            groupKey: '4',
            groupName: 'Knight',
        );
        $this->character(
            '3',
            'Monk',
            70,
            '100',
            vocationKey: '10',
            vocationName: 'Exalted Monk',
            groupKey: '5',
            groupName: 'Monk',
        );

        $groups = app(ListPublicVocationGroups::class)->forWorld('primary');

        $this->assertSame(['4', '5', '0'], array_column($groups, 'key'));
        $this->assertSame(['Knight', 'Monk', 'None'], array_column($groups, 'name'));
        $this->assertSame(
            ['Rooker'],
            app(ListPublicCharacterHighscores::class)->list('primary', '0', 25, 1)->pluck('name')->all(),
        );
    }

    public function test_highscore_component_paginates_and_resets_page_when_filters_change(): void
    {
        config()->set('game-characters.highscores.default_results_per_page', 25);

        foreach (range(1, 26) as $id) {
            $this->character((string) $id, 'Character '.$id, 100 - $id, (string) $id);
        }

        Livewire::test(CharacterHighscores::class)
            ->assertSee('Character 1')
            ->assertDontSee('Character 26')
            ->call('nextPage')
            ->assertSee('Character 26')
            ->assertSee('26')
            ->set('vocation', '1')
            ->assertSet('paginators.page', 1)
            ->set('perPage', 50)
            ->assertSet('paginators.page', 1);
    }

    public function test_routes_are_localized_and_filtered_variants_are_noindex(): void
    {
        $this->seed(SeoPageSeeder::class);

        $this->get('/highscores')
            ->assertOk()
            ->assertSee('Highscores')
            ->assertSee('rel="canonical"', false)
            ->assertDontSee('Primary');

        $this->get('/pl/highscores')->assertOk()->assertSee('Rankingi');
        $this->get('/br/highscores')->assertOk()->assertSee('Ranking');
        $this->get('/highscores?vocation=0&per_page=25')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    /** @SuppressWarnings("PHPMD.ExcessiveParameterList") */
    private function character(
        string $id,
        string $name,
        int $level,
        string $experience,
        string $vocationKey = '1',
        string $vocationName = 'Knight',
        string $groupKey = '1',
        string $groupName = 'Knight',
        bool $visible = true,
        bool $privileged = false,
        bool $missing = false,
        string $serverKey = 'primary',
    ): GameCharacter {
        return GameCharacter::query()->create([
            'server_key' => $serverKey,
            'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6',
            'external_character_id' => $id,
            'external_account_id' => 'account-'.$id,
            'name' => $name,
            'name_normalized' => mb_strtolower($name),
            'level' => $level,
            'experience' => $experience,
            'vocation_key' => $vocationKey,
            'vocation_name' => $vocationName,
            'vocation_group_key' => $groupKey,
            'vocation_group_name' => $groupName,
            'sex_key' => 'male',
            'visible' => $visible,
            'privileged' => $privileged,
            'source_missing_at' => $missing ? now() : null,
        ]);
    }
}
