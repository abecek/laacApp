<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Data\HighscoreCategoryData;
use App\Application\GameCharacter\Profiles\PublicCharacterConfiguration;
use App\Application\GameCharacter\Profiles\SearchPublicCharacters;
use App\Application\GameCharacter\Profiles\ShowPublicCharacter;
use App\Application\GameCharacter\ViewModels\PublicCharacterPresentation;
use App\Application\GameDriver\GameHighscoreRegistry;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Livewire\Public\GameCharacter\CharacterSearch;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\View\ComponentSlot;
use Livewire\Livewire;
use Tests\TestCase;

class PublicCharacterCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('game-worlds.default', 'primary');
        config()->set('game-worlds.worlds', [
            'primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true],
            'secondary' => ['name' => 'Secondary', 'server_key' => 'secondary', 'public' => true],
            'private' => ['name' => 'Private', 'server_key' => 'private', 'public' => false],
        ]);
    }

    public function test_search_uses_character_visibility_without_inheriting_account_ownership_state(): void
    {
        $this->eligibleCharacter('primary', '1', '101', 'Alpha Knight');
        $this->eligibleCharacter('primary', '2', '102', 'Alpha Hidden', visible: false);
        $this->eligibleCharacter('primary', '3', '103', 'Alpha Missing', missing: true);
        $this->character('primary', '4', '104', 'Alpha Unlinked');
        $this->linkedCharacter('primary', '5', '105', 'Alpha Pending', GameAccountLinkStatus::Pending);
        $this->linkedCharacter(
            'primary',
            '6',
            '106',
            'Alpha Suspended',
            GameAccountLinkStatus::Active,
            PublicUserStatus::Suspended,
        );
        $this->privilegedLinkedCharacter('primary', '7', '107', 'Alpha Privileged');
        $this->character('primary', '8', '108', 'Alpha God', privileged: true);

        $results = app(SearchPublicCharacters::class)->search('primary', 'alpha', 1);

        $this->assertSame([
            'Alpha Knight',
            'Alpha Pending',
            'Alpha Privileged',
            'Alpha Suspended',
            'Alpha Unlinked',
        ], $results->pluck('name')->all());
    }

    public function test_search_is_prefix_based_and_treats_sql_and_like_metacharacters_as_literals(): void
    {
        $this->eligibleCharacter('primary', '1', '101', 'Alpha Knight');
        $this->eligibleCharacter('primary', '2', '102', 'Knight Alpha');

        $search = app(SearchPublicCharacters::class);

        $this->assertSame(['Alpha Knight'], $search->search('primary', '  ALPHA  ', 1)->pluck('name')->all());
        $this->assertSame([], $search->search('primary', 'pha', 1)->pluck('name')->all());
        $this->assertSame([], $search->search('primary', 'al%', 1)->pluck('name')->all());
        $this->assertSame([], $search->search('primary', "al_' OR 1=1 --", 1)->pluck('name')->all());
        $this->assertTrue(GameCharacter::query()->exists());
    }

    public function test_search_is_isolated_by_public_world_and_supports_the_same_name_in_two_worlds(): void
    {
        $this->eligibleCharacter('primary', '1', '101', 'Shared Name', level: 10);
        $this->eligibleCharacter('secondary', '1', '201', 'Shared Name', level: 80);
        $this->eligibleCharacter('private', '1', '301', 'Private Name', level: 100);

        $primary = app(SearchPublicCharacters::class)->search('primary', 'shared', 1);
        $secondary = app(SearchPublicCharacters::class)->search('secondary', 'shared', 1);

        $this->assertSame([10], $primary->pluck('level')->all());
        $this->assertSame([80], $secondary->pluck('level')->all());

        $this->expectException(\InvalidArgumentException::class);
        app(SearchPublicCharacters::class)->search('private', 'private', 1);
    }

    public function test_public_profile_uses_world_and_the_same_eligibility_policy_as_search(): void
    {
        $profile = $this->eligibleCharacter('primary', '1', '101', 'Profile Knight', level: 42);
        $profile->forceFill([
            'experience' => '123456789012345678',
            'vocation_key' => '12',
            'vocation_name' => 'Druid',
            'sex_key' => '0',
            'last_login_at' => null,
        ])->save();
        $this->character('primary', '2', '102', 'Source Hidden Knight', visible: false);
        $this->eligibleCharacter('secondary', '1', '201', 'Profile Knight', level: 90);

        $this->get(route('characters.show', ['characterName' => 'Profile Knight']))
            ->assertOk()
            ->assertSee('Profile Knight')
            ->assertSee('42')
            ->assertSee('123,456,789,012,345,678')
            ->assertSee('Druid')
            ->assertDontSee('>12<', false)
            ->assertSee('Female')
            ->assertSee('Never')
            ->assertSeeInOrder(['Guild', 'No data', 'House', 'No data'])
            ->assertDontSee('Unknown')
            ->assertDontSee('>90<', false);

        $this->get(route('characters.show', ['characterName' => 'Source Hidden Knight']))
            ->assertNotFound();
    }

    public function test_single_world_catalog_does_not_render_the_redundant_world_name(): void
    {
        config()->set('game-worlds.worlds', [
            'primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true],
        ]);
        $character = $this->eligibleCharacter('primary', '1', '101', 'Warlock');
        $character->forceFill(['vocation_key' => '12', 'vocation_name' => 'Druid'])->save();

        Livewire::withQueryParams(['q' => 'warlock'])
            ->test(CharacterSearch::class)
            ->assertSee('Warlock')
            ->assertSee('/characters/Warlock', false)
            ->assertDontSee('/characters/primary/Warlock', false)
            ->assertDontSee('Primary');

        $this->get(route('localized.characters.show', [
            'locale' => 'pl',
            'characterName' => 'Warlock',
        ]))
            ->assertOk()
            ->assertSee('Warlock')
            ->assertSee('Druid')
            ->assertDontSee('Primary');

        $this->get('/pl/characters/primary/Warlock')->assertNotFound();
    }

    public function test_profile_labels_no_vocation_without_changing_source_data(): void
    {
        $character = $this->eligibleCharacter('primary', '1', '101', 'Rook Player');
        $character->forceFill(['vocation_key' => '0', 'vocation_name' => 'None'])->save();
        $this->get('/characters/Rook%20Player')->assertOk()->assertViewHas('vocationLabel', 'No Vocation');
        $this->get('/pl/characters/Rook%20Player')->assertOk()->assertViewHas('vocationLabel', 'Brak profesji');
        $this->get('/br/characters/Rook%20Player')->assertOk()->assertViewHas('vocationLabel', 'Sem vocação');
        $this->assertSame('None', $character->refresh()->vocation_name);
        $presentation = app(PublicCharacterPresentation::class);
        app()->setLocale('en');
        $this->assertSame('Knight', $presentation->vocationLabel('Knight'));
        $this->assertSame('No Vocation', $presentation->vocationLabel('No Vocation'));
        $this->assertSame('Unknown', $presentation->vocationLabel(null));
    }

    public function test_profile_shows_observed_skills_in_catalog_order_without_opening_the_game_database(): void
    {
        config([
            'game-driver.driver' => 'tfs',
            'game-driver.profile' => 'custom-skills',
        ]);
        app(GameHighscoreRegistry::class)->register('tfs', 'custom-skills', [
            new HighscoreCategoryData('level', 'Level'),
            new HighscoreCategoryData('alchemy', 'Alchemy'),
            new HighscoreCategoryData('magic_level', 'Magic Level'),
            new HighscoreCategoryData('not_observed', 'Not observed'),
        ]);
        $character = $this->eligibleCharacter('primary', '1', '101', 'Profile Knight');
        $character->forceFill(['driver_profile' => 'custom-skills', 'experience' => '123456789012345678'])->save();
        $other = $this->eligibleCharacter('primary', '2', '102', 'Other Knight');
        foreach ([
            [$character->id, 'magic_level', 55],
            [$character->id, 'alchemy', 0],
            [$character->id, 'not_in_catalog', 999],
            [$other->id, 'not_observed', 99],
        ] as [$id, $key, $value]) {
            DB::connection('app')->table('game_character_skills')->insert([
                'game_character_id' => $id, 'skill_key' => $key, 'value' => $value, 'progress' => 1234,
            ]);
        }
        DB::listen(fn ($query) => $this->assertSame('app', $query->connectionName));

        $this->get('/characters/Profile%20Knight')->assertOk()
            ->assertSeeInOrder(['Character profile', 'Skills', 'Alchemy', 'Magic Level', 'Recent deaths', 'Back'])
            ->assertSee('123,456,789,012,345,678')->assertSee('aria-labelledby="character-skills"', false)
            ->assertViewHas('character', static fn ($profile): bool => array_column($profile->skills, 'value') === [
                0, 55,
            ])
            ->assertDontSee('Not observed')->assertDontSee('1234');
        $this->get('/pl/characters/Profile%20Knight')->assertOk()->assertSee('Umiejętności')
            ->assertSee("123\u{202F}456\u{202F}789\u{202F}012\u{202F}345\u{202F}678");
        $this->get('/br/characters/Profile%20Knight')->assertOk()->assertSee('Habilidades')
            ->assertSee('123.456.789.012.345.678');
        $this->get('/characters/Other%20Knight')->assertOk()->assertDontSee('character-skills', false);
    }

    public function test_profile_experience_formatting_preserves_unsigned_precision(): void
    {
        $this->assertSame(
            '18,446,744,073,709,551,615',
            app(PublicCharacterPresentation::class)->experienceLabel('18446744073709551615', 'en'),
        );
    }

    public function test_profile_flags_independently_show_placeholders_when_data_is_unavailable(): void
    {
        $this->eligibleCharacter('primary', '1', '101', 'Profile Knight');
        $path = '/characters/Profile%20Knight';
        config(['game-characters.profile.show_outfit' => false, 'game-characters.profile.show_equipment' => false]);
        $this->get($path)->assertOk()->assertDontSee('character-outfit')->assertDontSee('character-equipment');

        config(['game-characters.profile.show_outfit' => true]);
        $this->get($path)->assertOk()->assertSeeInOrder([
            'Character profile', 'Outfit information is not available yet.', 'Experience',
        ])
            ->assertDontSee('character-equipment');

        config(['game-characters.profile.show_equipment' => true]);
        $this->get($path)->assertOk()->assertSee('Outfit information is not available yet.')
            ->assertSee('Equipment information is not available yet.');

        config(['game-characters.profile.show_outfit' => false]);
        $this->get('/pl'.$path)->assertOk()->assertDontSee('character-outfit')
            ->assertSee('Dane o ekwipunku nie są jeszcze dostępne.');
    }

    public function test_optional_profile_slots_require_content_and_independent_operator_flags(): void
    {
        $this->eligibleCharacter('primary', '1', '101', 'Profile Knight');
        $data = [
            'character' => app(ShowPublicCharacter::class)->find('Profile Knight'),
            'vocationLabel' => 'Knight', 'sexLabel' => 'Male', 'lastLoginLabel' => 'Never', 'experienceLabel' => '100',
            'guild' => new ComponentSlot('Known guild'),
            'house' => new ComponentSlot(' '),
            'outfit' => new ComponentSlot('Provided outfit'),
            'equipment' => new ComponentSlot('Provided equipment'),
        ];
        $config = app(PublicCharacterConfiguration::class);
        config(['game-characters.profile.show_outfit' => true, 'game-characters.profile.show_equipment' => false]);
        $this->view('components.character.profile', $data + ['profileSections' => $config->profileSections()])
            ->assertSeeInOrder(['Guild', 'Known guild', 'House', 'No data'])
            ->assertSee('Provided outfit')->assertDontSee('Provided equipment');

        config(['game-characters.profile.show_outfit' => false, 'game-characters.profile.show_equipment' => true]);
        $this->view('components.character.profile', $data + ['profileSections' => $config->profileSections()])
            ->assertSee('Provided equipment')->assertDontSee('Provided outfit');
    }

    public function test_profile_role_and_ban_indicators_are_hidden_without_explicit_data(): void
    {
        $this->eligibleCharacter('primary', '1', '101', 'Profile Knight');
        $this->get('/characters/Profile%20Knight')->assertOk()->assertDontSee('Game account banned')
            ->assertDontSee('Senior Tutor');

        $this->view('components.character.profile', [
            'character' => app(ShowPublicCharacter::class)->find('Profile Knight'),
            'vocationLabel' => 'Knight', 'sexLabel' => 'Male', 'lastLoginLabel' => 'Never', 'experienceLabel' => '100',
            'profileSections' => app(PublicCharacterConfiguration::class)->profileSections(),
            'publicRoleLabel' => 'Senior Tutor', 'gameAccountBanned' => true,
        ])->assertSeeInOrder(['Profile Knight', 'Senior Tutor', 'Game account banned', 'Experience']);
    }

    public function test_ambiguous_character_name_fails_closed_instead_of_selecting_an_arbitrary_profile(): void
    {
        $this->eligibleCharacter('primary', '1', '101', 'Duplicate Knight');
        $this->eligibleCharacter('primary', '2', '102', 'Duplicate Knight');

        $this->get(route('characters.show', ['characterName' => 'Duplicate Knight']))
            ->assertNotFound();
    }

    public function test_character_catalog_routes_are_available_with_and_without_locale_prefix(): void
    {
        $this->get(route('characters.index'))->assertOk()->assertSee('Character Search');
        $this->get(route('localized.characters.index', ['locale' => 'pl']))
            ->assertOk()
            ->assertSee('Wyszukiwanie postaci');
    }

    public function test_livewire_search_runs_only_after_submission_and_paginates_bounded_results(): void
    {
        config()->set('game-characters.search.results_per_page', 1);
        $this->eligibleCharacter('primary', '1', '101', 'Alpha Knight');
        $this->eligibleCharacter('primary', '2', '102', 'Alpine Knight');

        Livewire::test(CharacterSearch::class)
            ->assertDontSee('Alpha Knight')
            ->set('worldKey', 'primary')
            ->set('query', 'a')
            ->call('submitSearch')
            ->assertHasErrors(['query'])
            ->set('query', 'a')
            ->assertDontSee('Alpha Knight')
            ->set('query', 'al')
            ->call('submitSearch')
            ->assertSee('Alpha Knight')
            ->assertDontSee('Alpine Knight');

        Livewire::withQueryParams(['q' => 'al'])
            ->test(CharacterSearch::class)
            ->assertSee('Alpha Knight')
            ->call('nextPage')
            ->assertSee('Alpine Knight')
            ->assertDontSee('Alpha Knight');
    }

    public function test_livewire_search_reports_a_high_public_rate_limit_without_querying_again(): void
    {
        config()->set('game-characters.search.guest_rate_limit', 1);
        $this->eligibleCharacter('primary', '1', '101', 'Alpha Knight');

        Livewire::test(CharacterSearch::class)
            ->set('worldKey', 'primary')
            ->set('query', 'alpha')
            ->call('submitSearch')
            ->assertSee('Alpha Knight')
            ->set('query', 'another')
            ->call('submitSearch')
            ->assertSee('Too many searches.')
            ->assertDontSee('Alpha Knight');
    }

    private function eligibleCharacter(
        string $serverKey,
        string $characterId,
        string $accountId,
        string $name,
        int $level = 20,
        bool $visible = true,
        bool $missing = false,
    ): GameCharacter {
        return $this->linkedCharacter(
            $serverKey,
            $characterId,
            $accountId,
            $name,
            GameAccountLinkStatus::Active,
            PublicUserStatus::Active,
            $level,
            $visible,
            $missing,
        );
    }

    private function linkedCharacter(
        string $serverKey,
        string $characterId,
        string $accountId,
        string $name,
        GameAccountLinkStatus $linkStatus,
        PublicUserStatus $userStatus = PublicUserStatus::Active,
        int $level = 20,
        bool $visible = true,
        bool $missing = false,
    ): GameCharacter {
        $user = User::factory()->create(['status' => $userStatus]);
        UserGameAccountLink::query()->create([
            'user_id' => $user->getKey(),
            'server_key' => $serverKey,
            'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => $accountId,
            'status' => $linkStatus,
            'last_reconciled_at' => now(),
        ]);

        return $this->character($serverKey, $characterId, $accountId, $name, $level, $visible, $missing);
    }

    private function privilegedLinkedCharacter(
        string $serverKey,
        string $characterId,
        string $accountId,
        string $name,
    ): void {
        $this->eligibleCharacter($serverKey, $characterId, $accountId, $name);
        GameAccountReconstruction::query()->create([
            'server_key' => $serverKey,
            'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => $accountId,
            'account_name' => 'Privileged Account',
            'account_name_normalized' => 'privileged account',
            'email' => null,
            'email_normalized' => null,
            'privileged' => true,
            'status' => GameAccountReconstructionStatus::Excluded,
            'imported_at' => now(),
            'last_imported_at' => now(),
        ]);
    }

    private function character(
        string $serverKey,
        string $characterId,
        string $accountId,
        string $name,
        int $level = 20,
        bool $visible = true,
        bool $missing = false,
        bool $privileged = false,
    ): GameCharacter {
        return GameCharacter::query()->create([
            'server_key' => $serverKey,
            'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6',
            'external_character_id' => $characterId,
            'external_account_id' => $accountId,
            'name' => $name,
            'name_normalized' => mb_strtolower(trim($name)),
            'level' => $level,
            'experience' => '1000',
            'vocation_key' => '1',
            'vocation_name' => 'Knight',
            'sex_key' => '1',
            'visible' => $visible,
            'privileged' => $privileged,
            'last_login_at' => now()->subDay(),
            'last_logout_at' => now()->subHour(),
            'source_missing_at' => $missing ? now() : null,
        ]);
    }
}
