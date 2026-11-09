<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Livewire\Public\GameGuild\GuildRecruitment;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildRecruitmentListingTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private GameGuild $guild;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test']);
        $this->driver = new FakeGuildDriver;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1', 'name' => 'Knights',
            'leader_id' => '42', 'creationdata' => 1000]], 'ranks' => [], 'memberships' => [], 'invites' => []]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->user = User::factory()->create();
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
        $this->actingAs($this->user);
    }

    public function test_default_page_size_pagination_and_both_creation_sort_orders_are_stable(): void
    {
        $records = collect(range(1, 53))->map(fn () => $this->request());
        $form = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $form->assertSet('perPage', 25)->assertViewHas('requests', function ($page) use ($records): bool {
            return $page->total() === 53 && $page->count() === 25 && $page->first()->id === $records->last()->id;
        });
        $form->call('gotoPage', 3)->assertViewHas('requests', function ($page): bool {
            return $page->currentPage() === 3 && $page->count() === 3;
        });
        $form->set('requestSort', 'oldest')->assertViewHas('requests', function ($page) use ($records): bool {
            return $page->currentPage() === 1 && $page->first()->id === $records->first()->id;
        });
        $form->set('perPage', 50)->assertViewHas('requests', fn ($page): bool => $page->count() === 50);
        $form->set('perPage', 100)->assertViewHas('requests', fn ($page): bool => $page->count() === 53);
    }

    public function test_state_and_kind_filters_combine_and_reset_without_changing_invitation_input(): void
    {
        $wanted = $this->request(['kind' => 'invitation', 'state' => 'cancelled']);
        $this->request(['kind' => 'application', 'state' => 'cancelled']);
        $this->request(['kind' => 'invitation', 'state' => 'pending']);
        $form = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $form->set('requestKind', 'invitation')->set('requestState', 'cancelled')->call('filterRequests')
            ->assertHasNoErrors()->assertViewHas('requests', function ($page) use ($wanted): bool {
                return $page->total() === 1 && $page->first()->id === $wanted->id;
            });
        $form->set('characterName', 'Unsent Invite')->set('message', 'Unsent message')->call('resetFilters')
            ->assertSet('requestKind', '')->assertSet('requestState', '')->assertSet('perPage', 25)
            ->assertSet('characterName', 'Unsent Invite')->assertSet('message', 'Unsent message')
            ->assertViewHas('requests', fn ($page): bool => $page->total() === 3);
    }

    public function test_search_matches_recorded_actors_literally_and_never_interprets_sql_or_wildcards(): void
    {
        $wanted = $this->request(['invited_by_character_name' => 'Percent %_ Hero']);
        $this->request(['invited_by_character_name' => 'Percent Ordinary Hero']);
        $cancelled = $this->request(['state' => 'cancelled', 'cancelled_by_character_name' => 'Cancel Knight']);
        $form = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $form->set('requestQuery', '%')->call('filterRequests')->assertHasNoErrors()
            ->assertViewHas('requests', fn ($page): bool => $page->total() === 1 && $page->first()->id === $wanted->id);
        $form->set('requestQuery', '_')->call('filterRequests')
            ->assertViewHas('requests', fn ($page): bool => $page->total() === 1);
        $form->set('requestQuery', 'cancel knight')->call('filterRequests')
            ->assertViewHas('requests', fn ($page): bool => $page->first()->id === $cancelled->id);
        $form->set('requestQuery', "' OR 1=1 --")->call('filterRequests')
            ->assertViewHas('requests', fn ($page): bool => $page->total() === 0);
        $this->assertDatabaseCount('guild_recruitment_requests', 3);
    }

    public function test_name_search_is_scoped_to_current_driver_profile(): void
    {
        $this->request(['character_id' => '99']);
        $character = GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'other', 'external_character_id' => '99', 'external_account_id' => '200',
            'name' => 'Target Knight', 'name_normalized' => 'target knight', 'level' => 25,
            'experience' => '4200', 'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true]);
        $form = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $form->set('requestQuery', 'target knight')->call('filterRequests')
            ->assertViewHas('requests', fn ($page): bool => $page->total() === 0);
        $character->update(['driver_profile' => 'test']);
        $form->call('filterRequests')->assertViewHas('requests', fn ($page): bool => $page->total() === 1);
    }

    public function test_filters_cannot_expand_member_visibility_or_include_other_guilds(): void
    {
        $wanted = $this->request(['actor_user_id' => $this->user->id,
            'invited_by_character_name' => 'Shared Sender']);
        $this->request(['actor_user_id' => User::factory()->create()->id,
            'invited_by_character_name' => 'Shared Sender']);
        $other = $this->guild->replicate();
        $other->forceFill(['external_id' => '2', 'name' => 'Other guild', 'name_normalized' => 'other guild'])->save();
        $this->request(['guild_id' => $other->id, 'actor_user_id' => $this->user->id,
            'invited_by_character_name' => 'Shared Sender']);
        $this->driver->role = 'member';
        Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id])
            ->set('requestQuery', 'Shared Sender')->set('requestKind', 'invitation')
            ->set('requestSort', 'oldest')->set('perPage', 100)
            ->call('filterRequests')->assertViewHas('requests', function ($page) use ($wanted): bool {
                return $page->total() === 1 && $page->first()->id === $wanted->id;
            });
    }

    public function test_invalid_sort_and_page_size_are_rejected_and_never_used_as_sql_or_unbounded_limits(): void
    {
        $this->request();
        Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id])
            ->set('requestSort', 'created_at; DROP TABLE guild_recruitment_requests')
            ->set('perPage', 999999)->call('filterRequests')->assertHasErrors(['requestSort', 'perPage'])
            ->assertViewHas('requests', fn ($page): bool => $page->perPage() === 25 && $page->total() === 1);
        $this->assertDatabaseCount('guild_recruitment_requests', 1);
    }

    public function test_updated_and_expiring_sort_orders_use_actual_dates_with_stable_ties(): void
    {
        $older = $this->request(['updated_at' => now()->subDay(), 'expires_at' => now()->addDay()]);
        $newer = $this->request(['updated_at' => now(), 'expires_at' => now()->addDays(2)]);
        $form = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $form->set('requestSort', 'updated')->assertViewHas('requests', function ($page) use ($newer): bool {
            return $page->first()->id === $newer->id;
        });
        $form->set('requestSort', 'expiring')->assertViewHas('requests', function ($page) use ($older): bool {
            return $page->first()->id === $older->id;
        });
    }

    public function test_listing_controls_are_restored_from_the_url_on_a_fresh_page_load(): void
    {
        $this->request(['state' => 'cancelled', 'invited_by_character_name' => 'Matched Sender',
            'message' => 'Visible filtered request']);
        $this->request(['state' => 'pending', 'message' => 'Other pending request']);
        $this->request(['state' => 'cancelled', 'kind' => 'application', 'message' => 'Other application']);
        $query = http_build_query(['q' => 'Matched Sender', 'state' => 'cancelled', 'kind' => 'invitation',
            'sort' => 'oldest', 'per_page' => 50]);
        $this->get('/account/guilds/'.$this->guild->id.'/recruitment?'.$query)->assertOk()
            ->assertSee('Visible filtered request')->assertDontSee('Other pending request')
            ->assertDontSee('Other application');
    }

    public function test_success_feedback_remains_visible_when_a_transition_removes_the_filtered_row(): void
    {
        $request = $this->request(['kind' => 'application']);
        Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id])
            ->set('requestState', 'pending')->call('decide', $request->id, 'reject')->assertHasNoErrors()
            ->assertViewHas('requests', fn ($page): bool => $page->total() === 0)
            ->assertSee('Recruitment request updated.');
    }

    /** @param array<string, mixed> $attributes */
    private function request(array $attributes = []): GuildRecruitmentRequest
    {
        return GuildRecruitmentRequest::query()->create(['guild_id' => $this->guild->id, 'character_id' => '99',
            'kind' => 'invitation', 'state' => 'pending', 'expires_at' => now()->addWeek(), ...$attributes]);
    }
}
