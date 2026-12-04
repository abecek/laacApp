<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Highscores\ListPublicCharacterHighscores;
use App\Application\GameCharacter\Highscores\PublicHighscoreConfiguration;
use App\Livewire\Public\GameCharacter\CharacterHighscores;
use App\Models\GameDriver\GameCharacter;
use Database\Seeders\SeoPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class PublicSkillHighscoresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('game-driver.driver', 'tfs');
        config()->set('game-driver.profile', 'nekiro-1.5-8.6');
        config()->set('game-worlds.default', 'primary');
        config()->set('game-worlds.worlds', [
            'primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true],
        ]);
    }

    public function test_skill_ranking_accepts_zero_and_five_distinguishes_missing_and_orders_ties(): void
    {
        $this->character('Zero', 0);
        $this->character('Five', 5);
        $this->character('Zulu', 10, '10');
        $this->character('Alpha', 10, '20');
        $this->character('Beta', 10, '20');
        $this->character('Absent', null);
        $this->character('Hidden', 999)->update(['visible' => false]);
        $this->character('Staff', 999)->update(['privileged' => true]);
        $this->character('Missing', 999)->update(['source_missing_at' => now()]);
        $this->character('Old Profile', 999)->update(['driver_profile' => 'old']);

        $ranking = app(ListPublicCharacterHighscores::class)->list('primary', null, 25, 1, 'sword');
        $this->assertSame(['Alpha', 'Beta', 'Zulu', 'Five', 'Zero'], $ranking->pluck('name')->all());
        $this->assertSame([10, 10, 10, 5, 0], $ranking->pluck('score')->all());
    }

    public function test_global_cap_bounds_totals_pages_and_last_page_after_vocation_filtering(): void
    {
        foreach (range(1, 205) as $number) {
            $this->character(sprintf('Player %03d', $number), $number);
        }
        $rook = $this->character('Rooker', 1);
        $rook->update(['vocation_group_key' => '0', 'vocation_group_name' => 'None']);
        $reader = app(ListPublicCharacterHighscores::class);
        $this->assertSame(200, $reader->list('primary', null, 50, 1, 'sword')->total());
        $this->assertSame(4, $reader->list('primary', null, 50, 1, 'level')->lastPage());
        $this->assertCount(0, $reader->list('primary', null, 50, 5, 'sword')->items());
        $this->assertSame(['Rooker'], $reader->list('primary', '0', 25, 1, 'sword')->pluck('name')->all());
        config()->set('game-highscores.maximum_results', 63);
        $lastPage = $reader->list('primary', null, 50, 2, 'sword');
        $this->assertSame(63, $lastPage->total());
        $this->assertCount(13, $lastPage->items());
        $this->assertSame(range(51, 63), $lastPage->pluck('position')->all());
    }

    public function test_category_changes_reset_pagination_and_public_routes_never_query_the_game_database(): void
    {
        $this->seed(SeoPageSeeder::class);
        foreach (range(1, 26) as $number) {
            $this->character(sprintf('Player %03d', $number), 30 - $number);
        }
        DB::listen(fn ($query) => $this->assertSame('app', $query->connectionName));
        Livewire::test(CharacterHighscores::class)->set('perPage', 25)->call('gotoPage', 2)
            ->set('category', 'sword')->assertSet('paginators.page', 1)->assertSee('Player 001')
            ->call('gotoPage', 2)->assertSee('Player 026')->set('category', "sword' OR 1=1 --")
            ->assertSet('category', 'level')->assertSet('paginators.page', 1)
            ->set('category', 'sword')->set('perPage', 100)->assertSet('paginators.page', 1);
        $this->get('/pl/highscores?category=sword')->assertOk()->assertSee('Walka mieczem')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('category=sword', false);
        $this->get('/br/highscores?category=fishing')->assertOk()->assertSee('Pesca');
    }

    public function test_profile_configuration_controls_category_order_default_and_disabled_categories(): void
    {
        config()->set('game-highscores.profiles', ['tfs' => ['nekiro-1.5-8.6' => [
            'categories' => ['sword', 'level'], 'default_category' => 'sword',
        ]]]);
        $configuration = app(PublicHighscoreConfiguration::class);
        $this->assertSame(['sword', 'level'], array_column($configuration->categories(), 'key'));
        $this->assertSame('sword', $configuration->defaultCategory());
        Livewire::test(CharacterHighscores::class)->assertSet('category', 'sword')
            ->set('category', 'fishing')->assertSet('category', 'sword');
        $this->expectException(InvalidArgumentException::class);
        app(ListPublicCharacterHighscores::class)->list('primary', null, 25, 1, 'fishing');
    }

    public function test_invalid_category_configuration_is_not_silently_ignored(): void
    {
        config()->set('game-highscores.profiles', ['tfs' => ['nekiro-1.5-8.6' => ['categories' => ['injected']]]]);
        $this->expectException(InvalidArgumentException::class);
        app(PublicHighscoreConfiguration::class)->categories();
    }

    public function test_old_cached_configuration_without_the_new_file_keeps_the_safe_default(): void
    {
        config()->set('game-highscores', []);
        $this->assertSame(200, app(PublicHighscoreConfiguration::class)->maximumResults());
    }

    public function test_invalid_public_ceiling_is_rejected(): void
    {
        config()->set('game-highscores.maximum_results', 0);
        $this->expectException(InvalidArgumentException::class);
        app(PublicHighscoreConfiguration::class)->maximumResults();
    }

    private function character(string $name, ?int $skill, string $progress = '0'): GameCharacter
    {
        $character = GameCharacter::query()->create([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'external_character_id' => $name, 'external_account_id' => 'unlinked', 'name' => $name,
            'name_normalized' => strtolower($name), 'level' => 10, 'experience' => '100', 'vocation_key' => '0',
            'vocation_name' => 'None', 'vocation_group_key' => '1', 'vocation_group_name' => 'Knight',
            'sex_key' => 'male', 'visible' => true, 'privileged' => false,
        ]);
        if ($skill !== null) {
            DB::connection('app')->table('game_character_skills')->insert([
                'game_character_id' => $character->id, 'skill_key' => 'sword',
                'value' => $skill, 'progress' => $progress,
            ]);
        }

        return $character;
    }
}
