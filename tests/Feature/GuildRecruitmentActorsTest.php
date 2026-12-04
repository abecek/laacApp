<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Recruitment\GuildRecruitmentActors;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Application\GameGuild\Settings\ManageGuildSettings;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildRecruitmentAction;
use App\Livewire\Public\GameGuild\AccountGuilds;
use App\Livewire\Public\GameGuild\GuildInvitationForm;
use App\Livewire\Public\GameGuild\GuildRecruitment;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildInvite;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildRecruitmentActorsTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private GameGuild $guild;

    private User $officer;

    private User $recipient;

    private GameCharacter $leader;

    private GameCharacter $member;

    private GameCharacter $target;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test']);
        $this->driver = new FakeGuildDriver;
        $this->driver->characterRoles = ['42' => 'leader', '43' => 'member'];
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1', 'name' => 'Knights',
            'leader_id' => '42', 'creationdata' => 1000]], 'ranks' => [], 'memberships' => [], 'invites' => []]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->officer = User::factory()->create();
        $this->recipient = User::factory()->create();
        foreach ([[$this->officer, '100'], [$this->recipient, '200']] as [$user, $accountId]) {
            $user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
                'driver_profile' => 'test', 'external_account_id' => $accountId, 'status' => 'active']);
        }
        $this->leader = $this->character('42', '100', 'Guild Leader');
        $this->member = $this->character('43', '100', 'Guild Member');
        $this->target = $this->character('99', '200', 'Invited Knight');
    }

    public function test_inviter_selection_is_required_and_message_is_visible_and_escaped_for_recipient(): void
    {
        $this->actingAs($this->officer);
        $form = Livewire::test(GuildInvitationForm::class, ['guildId' => $this->guild->id]);
        $form->set('characterName', $this->target->name)->set('message', '<b>Join our guild!</b>')
            ->call('invite')->assertHasErrors('inviterCharacterId');
        $this->assertDatabaseCount('guild_recruitment_requests', 0);
        $form->set('inviterCharacterId', $this->leader->id)->call('invite')->assertHasNoErrors();
        $request = GuildRecruitmentRequest::query()->sole();
        $this->assertSame('42', $request->invited_by_character_id);
        $this->assertSame('Guild Leader', $request->invited_by_character_name);
        $this->assertSame('Guild Leader', GuildOperation::query()->where('action', 'recruitment_invitation')
            ->sole()->payload['after']['invited_by_character_name']);
        $this->actingAs($this->recipient);
        Livewire::test(AccountGuilds::class)->assertSee('Invited by')->assertSee('Guild Leader')
            ->assertSee('&lt;b&gt;Join our guild!&lt;/b&gt;', false)->assertDontSee('<b>Join our guild!</b>', false);
    }

    #[DataProvider('unauthorizedCharacters')]
    public function test_invitation_cannot_borrow_another_characters_officer_role(string $selection): void
    {
        $characterId = match ($selection) {
            'member' => $this->member->id,
            'foreign' => $this->target->id,
            'missing' => 99999,
            'departed' => $this->leader->id,
            default => throw new InvalidArgumentException('Unknown selection fixture.'),
        };
        if ($selection === 'departed') {
            $this->driver->characterRoles = ['43' => 'member'];
        }
        try {
            app(ManageGuildRecruitment::class)->invite($this->officer, $this->guild,
                $this->target->name, 'Welcome', $characterId);
            $this->fail('An unauthorized inviter was accepted.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('guild_recruitment_requests', 0);
            $this->assertDatabaseCount('guild_operations', 0);
        }
    }

    public function test_recipient_decline_automatically_records_the_invited_character_and_preserves_sender(): void
    {
        $request = $this->invitation();
        $this->actingAs($this->recipient);
        Livewire::test(AccountGuilds::class)->call('cancel', $request->id)->assertHasNoErrors()
            ->assertSee('Cancelled by')->assertSee('Invited Knight')->assertSee('Guild Leader');
        $this->assertSame('cancelled', $request->refresh()->state);
        $this->assertSame('99', $request->cancelled_by_character_id);
        $this->assertSame('Invited Knight', $request->cancelled_by_character_name);
        $this->assertSame('Guild Leader', $request->invited_by_character_name);
        $this->assertNull($request->active_key);
        $this->assertSame('99', GuildOperation::query()->where('action', 'recruitment_cancel')
            ->sole()->payload['after']['cancelled_by_character_id']);
    }

    public function test_guild_cancellation_requires_a_modal_choice_and_rechecks_that_characters_current_role(): void
    {
        config()->set('game-guilds.account_burst', 100); // Exercise authorization independently of the burst limiter.
        $request = $this->invitation();
        $this->actingAs($this->officer);
        $form = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $form->call('cancelInvitation')->assertStatus(409);
        $form = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $form->call('openCancellation', $request->id)->assertSet('cancelRequestId', $request->id)
            ->call('cancelInvitation')->assertHasErrors('cancelCharacterId');
        $this->assertSame('pending', $request->refresh()->state);
        $form->set('cancelCharacterId', $this->member->id)->call('cancelInvitation')->assertForbidden();
        $this->assertSame('pending', $request->refresh()->state);
        $form = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $form->call('openCancellation', $request->id)->set('cancelCharacterId', $this->leader->id);
        $this->driver->characterRoles = ['43' => 'vice_leader'];
        $form->call('cancelInvitation')->assertForbidden();
        $this->assertSame('pending', $request->refresh()->state);
        $form = Livewire::test(GuildRecruitment::class, ['guildId' => $this->guild->id]);
        $form->call('openCancellation', $request->id)->set('cancelCharacterId', $this->member->id)
            ->call('cancelInvitation')->assertHasNoErrors()->assertSet('cancelRequestId', null)
            ->assertSet('cancelCharacterId', null)->assertSee('Cancelled by')->assertSee('Guild Member');
        $this->assertSame('43', $request->refresh()->cancelled_by_character_id);
        $this->assertSame('43', GuildOperation::query()->where('action', 'recruitment_cancel_invitation')
            ->sole()->payload['after']['cancelled_by_character_id']);
    }

    public function test_invitation_cannot_bypass_character_selection_by_using_the_old_reject_action(): void
    {
        $request = $this->invitation();
        try {
            app(ManageGuildRecruitment::class)->decide($this->officer, $request, 'reject');
            $this->fail('Invitation rejection bypassed actor selection.');
        } catch (GuildActionRejectedException) {
            $this->assertSame('pending', $request->refresh()->state);
        }
    }

    public function test_member_proposals_stay_in_review_even_if_the_same_account_has_a_leader(): void
    {
        $this->guild->update(['inviter_role' => 'member']);
        app(ManageGuildRecruitment::class)->invite($this->officer, $this->guild,
            $this->target->name, 'Private until approved', $this->member->id);
        $request = GuildRecruitmentRequest::query()->sole();
        $this->assertSame('officer_review', $request->state);
        $this->assertSame('Guild Member', $request->invited_by_character_name);
        $this->actingAs($this->recipient);
        Livewire::test(AccountGuilds::class)->assertDontSee('Private until approved');
        app(ManageGuildRecruitment::class)->decide($this->officer, $request, 'approve_invitation');
        Livewire::test(AccountGuilds::class)->assertSee('Private until approved')->assertSee('Guild Member');
    }

    public function test_old_requests_do_not_guess_sender_and_cancelled_names_survive_character_renames(): void
    {
        $request = $this->invitation();
        $request->update(['invited_by_character_id' => null, 'invited_by_character_name' => null]);
        $this->actingAs($this->recipient);
        Livewire::test(AccountGuilds::class)->assertSee('Invited by')->assertSee('Unavailable');
        app(ManageGuildRecruitment::class)->decide($this->recipient, $request, 'cancel');
        $this->target->update(['name' => 'Renamed Knight', 'name_normalized' => 'renamed knight']);
        Livewire::test(AccountGuilds::class)->assertSee('Renamed Knight')->assertSee('Invited Knight')
            ->assertSee('Cancelled by');
    }

    public function test_choices_exclude_foreign_characters_and_current_members_without_required_authority(): void
    {
        $actors = app(GuildRecruitmentActors::class);
        $this->assertSame([$this->leader->id], $actors->choices($this->officer, $this->guild)->modelKeys());
        $this->guild->update(['inviter_role' => 'member']);
        $this->assertCount(2, $actors->choices($this->officer, $this->guild));
        $this->assertSame([$this->leader->id],
            $actors->choices($this->officer, $this->guild, GuildRecruitmentAction::Cancel)->modelKeys());
    }

    #[DataProvider('officerRoles')]
    public function test_officer_alt_does_not_grant_officer_permissions_to_regular_alts(string $role): void
    {
        $this->driver->role = $role;
        $this->driver->characterRoles = ['42' => $role, '43' => 'member'];
        $actors = app(GuildRecruitmentActors::class);
        $this->assertSame([$this->leader->id],
            $actors->choices($this->officer, $this->guild, GuildRecruitmentAction::Cancel)->modelKeys());
        $this->expectException(AuthorizationException::class);
        $actors->selected($this->officer, $this->guild, $this->member->id, GuildRecruitmentAction::Cancel);
    }

    public function test_vice_leader_account_with_regular_alts_cannot_edit_leader_only_settings(): void
    {
        $this->driver->role = 'vice_leader';
        $this->driver->characterRoles = ['42' => 'vice_leader', '43' => 'member'];
        $this->expectException(AuthorizationException::class);
        app(ManageGuildSettings::class)->update($this->officer, $this->guild, [
            'description' => 'Forbidden change', 'recruitment_mode' => 'open', 'inviter_role' => 'member',
            'minimum_level' => 1, 'premium_required' => false,
        ]);
    }

    /** @return list<array{string}> */
    public static function officerRoles(): array
    {
        return [['leader'], ['vice_leader']];
    }

    public function test_account_requests_paginate_five_at_a_time_without_exposing_another_owners_requests(): void
    {
        foreach (range(1, 23) as $index) {
            GuildRecruitmentRequest::query()->create(['guild_id' => $this->guild->id,
                'character_id' => $this->target->external_character_id, 'kind' => 'invitation',
                'state' => 'cancelled', 'message' => sprintf('Recipient request %02d', $index),
                'expires_at' => now()->addWeek()]);
        }
        GuildRecruitmentRequest::query()->create(['guild_id' => $this->guild->id,
            'character_id' => $this->leader->external_character_id, 'kind' => 'invitation',
            'state' => 'pending', 'message' => 'Another account private request', 'expires_at' => now()->addWeek()]);
        $this->actingAs($this->recipient);
        $form = Livewire::test(AccountGuilds::class);
        $form->assertViewHas('requests', function ($page): bool {
            return $page->total() === 23 && $page->count() === 5 && $page->perPage() === 5;
        })->assertSee('Recipient request 23')->assertDontSee('Recipient request 13')
            ->assertDontSee('Another account private request')
            ->assertSee('aria-current="page" class="laac-pagination-control"', false)->assertDontSee('bg-white', false)
            ->assertSee("nextPage('guildRequestsPage')", false);
        $form->call('nextPage', 'guildRequestsPage')->assertViewHas('requests', function ($page): bool {
            return $page->currentPage() === 2 && $page->count() === 5;
        })->assertSee('Recipient request 18')->assertDontSee('Recipient request 23');
        $form->call('gotoPage', 5, 'guildRequestsPage')->assertViewHas('requests', function ($page): bool {
            return $page->currentPage() === 5 && $page->count() === 3;
        })->assertSee('Recipient request 01')->assertDontSee('Recipient request 13');
        $form->call('previousPage', 'guildRequestsPage')->assertViewHas('requests', function ($page): bool {
            return $page->currentPage() === 4;
        });
    }

    public function test_account_request_pagination_is_independent_of_native_invitation_pagination(): void
    {
        foreach (range(1, 12) as $index) {
            $character = $this->character((string) (100 + $index), '200', 'Recipient Character '.$index);
            GuildRecruitmentRequest::query()->create(['guild_id' => $this->guild->id,
                'character_id' => $character->external_character_id, 'kind' => 'invitation',
                'state' => 'pending', 'expires_at' => now()->addWeek()]);
            GameGuildInvite::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
                'driver_profile' => 'test', 'external_id' => $character->external_character_id.':1',
                'guild_id' => '1', 'character_id' => $character->external_character_id,
                'data' => [], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        }
        $this->actingAs($this->recipient);
        $form = Livewire::test(AccountGuilds::class);
        $form->call('nextPage', 'guildRequestsPage')
            ->assertViewHas('requests', fn ($page): bool => $page->currentPage() === 2)
            ->assertViewHas('sourceInvites', fn ($page): bool => $page->currentPage() === 1);
        $form->call('nextPage', 'sourceInvitesPage')
            ->assertViewHas('requests', fn ($page): bool => $page->currentPage() === 2)
            ->assertViewHas('sourceInvites', fn ($page): bool => $page->currentPage() === 2);
    }

    /** @return list<array{string}> */
    public static function unauthorizedCharacters(): array
    {
        return [['member'], ['foreign'], ['missing'], ['departed']];
    }

    private function invitation(): GuildRecruitmentRequest
    {
        app(ManageGuildRecruitment::class)->invite($this->officer, $this->guild,
            $this->target->name, 'Welcome to Knights', $this->leader->id);

        return GuildRecruitmentRequest::query()->sole();
    }

    private function character(string $externalId, string $accountId, string $name): GameCharacter
    {
        return GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_character_id' => $externalId, 'external_account_id' => $accountId,
            'name' => $name, 'name_normalized' => mb_strtolower($name), 'level' => 25, 'experience' => '4200',
            'vocation_key' => '4', 'vocation_name' => 'Knight', 'sex_key' => 'male', 'visible' => true,
            'privileged' => false]);
    }
}
