<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameGuild\War\ReadPublicGuildWarCards;
use App\Livewire\Public\GameGuild\GuildWarList;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GameGuildWarKill;
use App\Models\GameGuild\GuildWarAgreement;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicGuildWarListTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, GameGuild> */
    private array $guilds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        Cache::flush();
        config()->set(['game-driver.driver' => 'tfs', 'game-driver.profile' => 'test',
            'game-guilds.enabled' => true, 'game-guilds.wars_enabled' => true]);
        foreach ([1 => 'Attackers', 2 => 'Defenders'] as $id => $name) {
            $this->guilds[$id] = GameGuild::query()->create([...$this->scope(), 'external_id' => (string) $id,
                'name' => $name, 'name_normalized' => strtolower($name), 'leader_id' => (string) $id,
                'source_created_at' => 100, 'last_sync_run_id' => 1, 'observed_at' => now(),
                'data' => ['creationdata' => 100]]);
        }
    }

    public function test_active_war_has_a_live_score_and_the_global_page_has_no_agreement_section(): void
    {
        $war = $this->war('active', 1);
        $this->kill($war, '1', 1);
        $this->kill($war, '2', 2);
        $this->kill($war, '2', 3);
        $card = app(ReadPublicGuildWarCards::class)->read(GameGuildWar::all())[$war->id];
        $this->assertSame('ongoing', $card->outcome);
        $this->assertSame(1, $card->one['kills']);
        $this->assertSame(2, $card->one['deaths']);
        $this->assertSame('0.50', $card->one['ratio']);
        $this->get('/guilds/wars')->assertOk()->assertSee('In progress')->assertSee('Current score')
            ->assertSee('Score 1 to 2')->assertSee('View war')->assertDontSee('War agreements')
            ->assertDontSee('War proposals are stored in LAAC.')->assertDontSee('Winner:');
    }

    #[DataProvider('outcomes')]
    public function test_confirmed_results_survive_retention_and_respect_peace_and_admin_decisions(
        string $outcome, string $expected,
    ): void {
        $war = $this->war('ended', 1);
        $agreement = $this->agreement($war, $outcome);
        $agreement->delete();
        $card = app(ReadPublicGuildWarCards::class)->read(GameGuildWar::all())[$war->id];
        $this->assertSame($outcome, $card->outcome);
        $this->assertSame(10, $card->one['kills']);
        $this->assertSame(2, $card->two['kills']);
        $this->get('/guilds/wars')->assertOk()->assertSee('Finished')->assertSee($expected)
            ->assertSee('Score 10 to 2');
    }

    /** @return array<string, array{string, string}> */
    public static function outcomes(): array
    {
        return ['aggressor wins' => ['one', 'Winner: Attackers'], 'defender wins' => ['two', 'Winner: Defenders'],
            'peace with unequal frags' => ['draw', 'Draw'], 'administrative no result' => ['unresolved', 'Unresolved']];
    }

    public function test_source_first_terminal_proof_is_visible_before_local_reconciliation(): void
    {
        $war = $this->war('ended', 1);
        $proof = ['war_id' => '1', 'started_at' => $war->data['started'], 'ended_at' => $war->data['ended'],
            'reason' => 'frag_limit', 'outcome' => 'two', 'one_kills' => 1, 'two_kills' => 5,
            'terminal_id' => 'death:source-event'];
        $war->update(['data' => [...$war->data, 'terminal_receipt' => json_encode($proof, JSON_THROW_ON_ERROR)]]);
        $card = app(ReadPublicGuildWarCards::class)->read(GameGuildWar::all())[$war->id];
        $this->assertSame('two', $card->outcome);
        $this->assertSame(5, $card->two['kills']);
        $this->get('/guilds/wars')->assertOk()->assertSee('Winner: Defenders');
        $war->update(['data' => [...$war->data, 'terminal_receipt' => '{"war_id":"another-war"}']]);
        $this->get('/guilds/wars')->assertOk()->assertSee('Result unavailable')->assertDontSee('Winner:');
    }

    public function test_an_ended_unmanaged_war_does_not_invent_a_winner_from_available_frags(): void
    {
        $war = $this->war('ended', 1);
        $this->kill($war, '1', 1);
        $this->get('/guilds/wars')->assertOk()->assertSee('Result unavailable')->assertDontSee('Winner:');
    }

    public function test_filters_reset_pagination_and_active_wars_appear_before_newer_finished_wars(): void
    {
        $this->war('active', 1)->update([
            'data' => ['name1' => 'Active first', 'name2' => 'Defenders', 'started' => 100],
        ]);
        foreach (range(2, 27) as $id) {
            $this->war('ended', $id);
        }
        $listing = Livewire::test(GuildWarList::class);
        $listing->assertSeeInOrder(['Active first', 'Attackers']);
        $listing->set('paginators.page', 2)->set('status', 'active')->assertSet('paginators.page', 1)
            ->assertSee('Active first')->assertDontSee('Attackers')
            ->set('status', 'ended')->assertDontSee('Active first')->assertSee('Attackers');
        $this->assertDatabaseCount('game_guild_wars', 27);
    }

    public function test_participant_links_and_localized_result_labels_are_safe(): void
    {
        $war = $this->war('ended', 1);
        $this->agreement($war, 'one');
        $url = public_route('guilds.show', ['guildId' => $this->guilds[1]->id]);
        $this->get('/guilds/wars')->assertOk()->assertSee('href="'.$url.'"', false);
        $this->get('/pl/guilds/wars')->assertOk()->assertSee('Zwycięzca: Attackers')->assertSee('Zakończona');
        $this->get('/br/guilds/wars')->assertOk()->assertSee('Vencedora: Attackers')->assertSee('Encerrada');
        $this->guilds[1]->delete();
        $this->get('/guilds/wars')->assertOk()->assertSee('Attackers')->assertDontSee('href="'.$url.'"', false);
    }

    public function test_page_card_reads_use_a_bounded_number_of_local_queries(): void
    {
        foreach (range(1, 25) as $id) {
            $this->war('active', $id);
        }
        $wars = GameGuildWar::all();
        $connection = DB::connection('app');
        $connection->enableQueryLog();
        $connection->flushQueryLog();
        app(ReadPublicGuildWarCards::class)->read($wars);
        $this->assertLessThanOrEqual(4, count($connection->getQueryLog()));
        $connection->disableQueryLog();
    }

    public function test_guild_profile_reuses_war_cards_before_agreements(): void
    {
        $war = $this->war('active', 1);
        $this->kill($war, '2', 1);
        $this->get('/guilds/'.$this->guilds[1]->id)->assertOk()
            ->assertSeeInOrder(['Guild wars', 'Current score', 'War agreements', 'This guild has no war agreements.'])
            ->assertSee('Score 0 to 1')->assertSee('View war');
        $this->actingAs(User::factory()->create())->get('/guilds/'.$this->guilds[1]->id)->assertOk()
            ->assertSeeText('This guild has no war agreements.');
        $war->update(['state' => 'ended', 'data' => [...$war->data, 'ended' => now()->timestamp]]);
        $this->agreement($war, 'two');
        $this->get('/guilds/'.$this->guilds[1]->id)->assertOk()->assertSee('Winner: Defenders')
            ->assertSee('War agreements')->assertDontSeeText('This guild has no war agreements.');
    }

    public function test_embedded_war_list_is_guild_scoped_and_has_independent_pagination(): void
    {
        foreach (range(1, 26) as $id) {
            $this->war('active', $id);
        }
        $outsider = $this->war('active', 27);
        $outsider->update(['guild_one_id' => '3', 'guild_two_id' => '4',
            'data' => [...$outsider->data, 'name1' => 'Unrelated guild']]);
        $old = $this->war('ended', 28);
        $old->update(['data' => [...$old->data, 'started' => 99, 'name1' => 'Earlier guild incarnation']]);
        $listing = Livewire::test(GuildWarList::class, ['guildId' => $this->guilds[1]->id]);
        $listing->assertDontSee('Unrelated guild')->assertDontSee('Earlier guild incarnation');
        $listing->assertViewHas('wars', fn ($wars): bool => $wars->getPageName() === 'guildWarsPage'
            && $wars->total() === 26 && $wars->perPage() === 25);
        $listing->set('paginators.guildWarsPage', 2)->set('status', 'ended')
            ->assertSet('paginators.guildWarsPage', 1)->assertSee('No recorded wars.');
    }

    public function test_result_precedes_status_on_all_public_war_views(): void
    {
        $war = $this->war('ended', 1);
        $this->agreement($war, 'two');
        foreach (['/guilds/wars', '/guilds/wars/'.$war->id, '/guilds/'.$this->guilds[1]->id] as $url) {
            $this->get($url)->assertOk()->assertSeeInOrder(['Winner: Defenders', 'Finished', 'Frag limit']);
        }
        Livewire::test(GuildWarList::class)->assertDontSee('Back');
    }

    public function test_war_and_guild_back_links_preserve_safe_referrers(): void
    {
        $war = $this->war('active', 1);
        $guildUrl = url('/guilds/'.$this->guilds[1]->id.'?guildWarsPage=2');
        $this->withHeader('referer', $guildUrl)->get('/guilds/wars/'.$war->id)->assertOk()
            ->assertSee('href="'.$guildUrl.'"', false);
        $warUrl = url('/guilds/wars/'.$war->id.'?page=2');
        $this->withHeader('referer', $warUrl)->get('/guilds/'.$this->guilds[1]->id)->assertOk()
            ->assertSee('href="'.$warUrl.'"', false);
        foreach (['https://foreign.example/path', url('/account'), url('/guilds/wars/'.$war->id)] as $referer) {
            $this->withHeader('referer', $referer)->get('/guilds/wars/'.$war->id)->assertOk()
                ->assertSee('href="'.public_route('guilds.wars').'"', false);
        }
    }

    public function test_war_detail_links_public_characters_and_guilds_but_not_hidden_characters(): void
    {
        $war = $this->war('active', 1);
        $this->kill($war, '1', 1);
        foreach (['Killer', 'Victim'] as $id => $name) {
            GameCharacter::query()->create([...$this->scope(), 'external_character_id' => (string) ($id + 1),
                'external_account_id' => '100', 'name' => $name, 'name_normalized' => strtolower($name),
                'level' => 8, 'experience' => 4200, 'vocation_key' => '0', 'sex_key' => 'male',
                'visible' => true, 'public_visible' => true, 'privileged' => false,
                'last_sync_run_id' => 1, 'observed_at' => now()]);
        }
        $response = $this->get('/guilds/wars/'.$war->id)->assertOk();
        $response->assertSeeInOrder(['Time (UTC)', 'Killer', 'Victim', 'Frag for'])
            ->assertSee('laac-table-frame')
            ->assertDontSee('Level at death');
        foreach (['Killer', 'Victim'] as $name) {
            $response->assertSee('href="'.public_route('characters.show', ['characterName' => $name]).'"', false);
        }
        foreach ($this->guilds as $guild) {
            $response->assertSee('href="'.public_route('guilds.show', ['guildId' => $guild->id]).'"', false);
        }
        GameCharacter::query()->where('name', 'Victim')->update(['public_visible' => false]);
        $this->get('/guilds/wars/'.$war->id)->assertOk()->assertSee('Victim')
            ->assertDontSee('href="'.public_route('characters.show', ['characterName' => 'Victim']).'"', false);
    }

    public function test_war_kill_table_has_a_four_column_empty_state_and_translated_headings(): void
    {
        $war = $this->war('active', 1);
        $this->get('/guilds/wars/'.$war->id)->assertOk()->assertSee('colspan="4"', false)
            ->assertSee('No recorded war kills.');
        $this->get('/pl/guilds/wars/'.$war->id)->assertOk()->assertSee('Ofiara')->assertSee('Frag dla');
        $this->get('/br/guilds/wars/'.$war->id)->assertOk()->assertSee('Vítima')->assertSee('Ponto para');
    }

    public function test_frags_are_attributed_to_recorded_guilds_even_when_characters_or_guilds_are_missing(): void
    {
        $war = $this->war('active', 1);
        $this->kill($war, '1', 1);
        $this->kill($war, '2', 2);
        $this->kill($war, '999', 3);
        $document = new DOMDocument;
        @$document->loadHTML($this->get('/guilds/wars/'.$war->id)->assertOk()->getContent());
        $cells = (new DOMXPath($document))->query('//tbody/tr/td[4]');
        $this->assertSame(['Unavailable', 'Defenders', 'Attackers'], array_map(
            fn ($cell): string => trim($cell->textContent), iterator_to_array($cells),
        ));
        $this->assertSame(public_route('guilds.show', ['guildId' => $this->guilds[2]->id]),
            (new DOMXPath($document))->evaluate('string(//tbody/tr[2]/td[4]/a/@href)'));
        $this->guilds[2]->delete();
        @$document->loadHTML($this->get('/guilds/wars/'.$war->id)->assertOk()->getContent());
        $cell = (new DOMXPath($document))->query('//tbody/tr/td[4]')->item(1);
        $this->assertSame('Defenders', trim($cell->textContent));
        $this->assertSame(0, (new DOMXPath($document))->query('//tbody/tr[2]/td[4]/a')->length);
    }

    private function war(string $state, int $id): GameGuildWar
    {
        return GameGuildWar::query()->create([...$this->scope(), 'external_id' => (string) $id,
            'guild_one_id' => '1', 'guild_two_id' => '2', 'state' => $state, 'last_sync_run_id' => 1,
            'observed_at' => now(), 'data' => ['name1' => 'Attackers', 'name2' => 'Defenders',
                'guild_one_id' => '1', 'guild_two_id' => '2', 'started' => now()->subHour()->timestamp,
                'ended' => $state === 'ended' ? now()->timestamp : 0]]);
    }

    private function agreement(GameGuildWar $war, string $outcome): GuildWarAgreement
    {
        return GuildWarAgreement::query()->create([...$this->scope(), 'guild_one_id' => $this->guilds[1]->id,
            'guild_two_id' => $this->guilds[2]->id, 'user_id' => User::factory()->create()->id,
            'external_war_id' => $war->external_id, 'state' => 'ended', 'outcome' => $outcome, 'mode' => 'consensual',
            'end_reason' => 'administrative', 'identities' => [
                'one' => ['id' => '1', 'created' => '100', 'owner' => '1', 'name' => 'Attackers'],
                'two' => ['id' => '2', 'created' => '100', 'owner' => '2', 'name' => 'Defenders']],
            'terms' => ['frag_limit' => 25, 'duration_days' => 3], 'final_score' => ['one' => 10, 'two' => 2],
            'started_at' => gmdate('Y-m-d H:i:s', $war->data['started']),
            'ended_at' => gmdate('Y-m-d H:i:s', $war->data['ended']), 'expires_at' => now()->addHour()]);
    }

    /** Seed one independently recorded kill, preserving bilateral deaths as the opposing kill count. */
    private function kill(GameGuildWar $war, string $guildId, int $id): void
    {
        GameGuildWarKill::query()->create([...$this->scope(), 'external_id' => (string) $id,
            'war_id' => $war->external_id, 'guild_id' => $guildId, 'target_guild_id' => $guildId === '1' ? '2' : '1',
            'occurred_at' => now()->timestamp, 'last_sync_run_id' => 1, 'observed_at' => now(),
            'data' => ['killer' => 'Killer', 'target' => 'Victim']]);
    }

    /** @return array<string, string> */
    private function scope(): array
    {
        return ['server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'test'];
    }
}
